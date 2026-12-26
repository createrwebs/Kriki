<?php

namespace App\Http\Controllers\Api;

use App\Lab\Booking\BookingDeposits;
use App\Lab\Booking\DepositNotDue;
use App\Http\Controllers\Controller;
use App\Lab\Booking\BookingCalendar;
use App\Lab\Booking\NotAnOfferedTime;
use App\Lab\Booking\SlotTaken;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceivedMail;
use App\Models\BookingService;
use App\Models\LabProject;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/** What a Builder site's booking section reads and sends: the services, the free times, and a new booking. */
final class SiteBookingController extends Controller
{
    public function __construct(private readonly BookingCalendar $calendar) {}

    public function services(LabProject $project): JsonResponse
    {
        $services = $project->bookingServices()->where('active', true)->get();
        abort_if($services->isEmpty(), 404, 'เว็บนี้ยังไม่เปิดรับจอง');
        [$first, $last] = $this->calendar->window($project);

        return response()->json([
            'services' => $services->map(fn (BookingService $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'duration_min' => $service->duration_min,
                'price' => $service->price_satang === null ? null : $service->price_satang / 100,
                'deposit' => $service->deposit_satang > 0 && $project->shopSettingsOrDefault()->acceptsStripe() ? $service->deposit_satang / 100 : null,
                'staff' => $this->calendar->staffFor($project, $service)->map(fn ($person) => ['id' => $person->id, 'name' => $person->name])->values(),
            ])->values(),
            'timezone' => $project->bookingSettingsOrDefault()->timezone,
            'hours_text' => $this->calendar->hoursText($project),
            'first_date' => $first,
            'last_date' => $last,
            'open_weekdays' => $this->openWeekdays($project),
            'closed_dates' => $project->bookingClosures()->whereDate('date', '>=', $first)->whereDate('date', '<=', $last)->orderBy('date')
                ->get()->map(fn ($closure) => $closure->date->format('Y-m-d'))->values(),
        ]);
    }

    public function slots(Request $request, LabProject $project): JsonResponse
    {
        $input = $request->validate(['service' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d'], 'staff' => ['nullable', 'integer']]);
        $service = $this->service($project, (int) $input['service']);
        $staff = $this->staff($project, $service, $input['staff'] ?? null);

        return response()->json(['date' => $input['date'], 'slots' => $this->calendar->slots($project, $service, $input['date'], $staff)]);
    }

    public function store(Request $request, LabProject $project): JsonResponse
    {
        $input = $request->validate([
            'service' => ['required', 'integer'],
            'start' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-.\s]{6,}$/'],
            'email' => ['nullable', 'string', 'email', 'max:254'],
            'note' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:200'],
            'staff' => ['nullable', 'integer'],
        ], [
            'name.required' => 'กรุณากรอกชื่อ',
            'phone.required' => 'กรุณากรอกเบอร์โทร',
            'phone.regex' => 'กรุณากรอกเบอร์โทรให้ถูกต้อง',
            'email.email' => 'กรุณากรอกอีเมลให้ถูกต้อง',
        ]);

        // A filled hidden field means a bot: answer as if it worked, keep nothing.
        if (filled($input['website'] ?? null)) return response()->json(['ok' => true], 201);

        $service = $this->service($project, (int) $input['service']);
        $start = $this->start($input['start'], $project->bookingSettingsOrDefault()->timezone);
        $staff = $this->staff($project, $service, $input['staff'] ?? null);

        try {
            [$booking, $token] = $this->calendar->book($project, $service, $start, [
                'name' => trim($input['name']), 'phone' => trim($input['phone']),
                'email' => $input['email'] ?? null, 'note' => isset($input['note']) ? trim($input['note']) : null,
            ], hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')), $staff);
        } catch (NotAnOfferedTime) {
            throw ValidationException::withMessages(['start' => 'เวลานี้ไม่เปิดให้จอง กรุณาเลือกเวลาจากรายการ']);
        } catch (SlotTaken) {
            return response()->json(['message' => 'เวลานี้มีคนจองแล้ว กรุณาเลือกเวลาอื่น'], 409);
        }

        // A booking that waits for its deposit is not kept yet: its emails go out when Stripe confirms the payment.
        if ($booking->status !== 'awaiting_deposit') {
            if (filled($booking->email)) Mail::to($booking->email)->queue(new BookingConfirmedMail($booking, $token));
            if (filled($project->user?->email)) Mail::to($project->user)->queue(new BookingReceivedMail($booking));
        }

        return response()->json(['ok' => true, 'booking' => [
            'service' => $booking->service_name,
            'staff' => $booking->staff_name,
            'start' => $start->toIso8601String(),
            'status' => $booking->status,
            ...($booking->status === 'awaiting_deposit' ? [
                'deposit' => $booking->deposit_satang / 100,
                'deposit_due_at' => $booking->deposit_due_at->toIso8601String(),
                'token' => $token,
            ] : []),
        ]], 201);
    }

    /** Sends the customer to Stripe to pay the deposit. The token is the one their booking answer carried. */
    public function deposit(Request $request, LabProject $project, BookingDeposits $deposits): JsonResponse
    {
        $input = $request->validate(['token' => ['required', 'string', 'size:48'], 'return_url' => ['required', 'string', 'max:500', 'url:https,http']]);
        $booking = $this->calendar->findByToken($input['token']);
        abort_if($booking === null || $booking->lab_project_id !== $project->id, 404, 'ไม่พบการจองนี้');
        $origin = rtrim((string) $request->header('Origin', ''), '/');
        if ($origin === '' || ! (str_starts_with($input['return_url'], $origin.'/') || $input['return_url'] === $origin)) {
            throw ValidationException::withMessages(['return_url' => 'The return address is not on this site.']);
        }

        try {
            return response()->json(['url' => $deposits->startCheckout($booking, $input['return_url'])]);
        } catch (DepositNotDue) {
            return response()->json(['message' => $booking->deposit_status === 'paid' ? 'ชำระมัดจำแล้ว' : 'หมดเวลาชำระมัดจำแล้ว กรุณาจองใหม่'], 409);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'เปิดหน้าชำระเงินไม่สำเร็จ ลองอีกครั้ง'], 502);
        }
    }

    /** Where a customer's booking stands, for the page they come back to after paying. */
    public function booking(Request $request, LabProject $project): JsonResponse
    {
        $booking = $this->calendar->findByToken((string) $request->query('token', ''));
        abort_if($booking === null || $booking->lab_project_id !== $project->id, 404, 'ไม่พบการจองนี้');

        return response()->json(['booking' => [
            'service' => $booking->service_name,
            'staff' => $booking->staff_name,
            'start' => $booking->starts_at->setTimezone($project->bookingSettingsOrDefault()->timezone)->toIso8601String(),
            'status' => $booking->status,
            'deposit' => $booking->deposit_satang === null ? null : $booking->deposit_satang / 100,
            'deposit_status' => $booking->deposit_status,
        ]]);
    }

    private function service(LabProject $project, int $id): BookingService
    {
        $service = $project->bookingServices()->whereKey($id)->where('active', true)->first();
        if (! $service) throw ValidationException::withMessages(['service' => 'บริการนี้ไม่เปิดให้จอง']);

        return $service;
    }

    /** Days anyone takes bookings: the site's own days, plus days an active person works their own hours. */
    private function openWeekdays(LabProject $project): array
    {
        $days = $project->bookingHours()->distinct()->pluck('weekday')->map(fn ($day) => (int) $day)->all();
        foreach ($project->bookingStaff()->where('active', true)->with('hours:id,booking_staff_id,weekday')->get() as $person) {
            $days = $person->hours->isEmpty() ? $days : [...$days, ...$person->hours->pluck('weekday')->map(fn ($day) => (int) $day)->all()];
        }
        $days = array_values(array_unique($days));
        sort($days);

        return $days;
    }

    /** The person the visitor picked, or null for anyone. Someone who does not offer this service is refused. */
    private function staff(LabProject $project, BookingService $service, mixed $id): ?int
    {
        if ($id === null) return null;
        if (! $this->calendar->staffFor($project, $service)->contains('id', (int) $id)) {
            throw ValidationException::withMessages(['staff' => 'ผู้ให้บริการคนนี้ไม่รับบริการนี้ กรุณาเลือกใหม่']);
        }

        return (int) $id;
    }

    /** "2026-12-28T10:00" means 10:00 in the site's time zone; a full time with an offset is taken as given. */
    private function start(string $value, string $timezone): CarbonImmutable
    {
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value) === 1) {
                return CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, $timezone);
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:[+-]\d{2}:\d{2}|Z)$/D', $value) === 1) {
                return CarbonImmutable::parse($value)->setTimezone($timezone);
            }
        } catch (Throwable) {
        }

        throw ValidationException::withMessages(['start' => 'เวลานี้ไม่เปิดให้จอง กรุณาเลือกเวลาจากรายการ']);
    }
}
