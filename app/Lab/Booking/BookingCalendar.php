<?php

namespace App\Lab\Booking;

use App\Models\Booking;
use App\Models\BookingService;
use App\Models\BookingSetting;
use App\Models\LabProject;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Works out which times a site's visitors may book, and books them without letting two people take the last place.
 * Opening hours are in the site's own time zone; bookings are stored in UTC.
 */
final class BookingCalendar
{
    private const THAI_MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    /**
     * The times still open for this service on this date ("Y-m-d" in the site's time zone).
     *
     * @return list<array{time: string, start: string, left: int}>
     */
    public function slots(LabProject $project, BookingService $service, string $date): array
    {
        return array_values(array_filter($this->grid($project, $service, $date), fn (array $slot) => $slot['left'] > 0));
    }

    /** The first and last dates a visitor may pick, in the site's time zone. */
    public function window(LabProject $project): array
    {
        $settings = $project->bookingSettingsOrDefault();
        $today = CarbonImmutable::now($settings->timezone)->startOfDay();

        return [$today->format('Y-m-d'), $today->addDays($settings->max_days_ahead)->format('Y-m-d')];
    }

    /**
     * Books one place at $start. The site's settings row is locked while the places are counted,
     * so two visitors who press at the same moment cannot both take the last place.
     *
     * @param  array{name: string, phone: string, email?: ?string, note?: ?string}  $customer
     * @return array{0: Booking, 1: string} the booking and the cancel token to send the customer
     *
     * @throws NotAnOfferedTime when $start is not one of the times this service offers that day
     * @throws SlotTaken when that time has no place left
     */
    public function book(LabProject $project, BookingService $service, CarbonImmutable $start, array $customer, ?string $ipHash = null): array
    {
        if ($service->lab_project_id !== $project->id || ! $service->active) {
            throw new InvalidArgumentException('This service cannot be booked on this site.');
        }

        $settings = $project->bookingSettings ?? $project->bookingSettings()->firstOrCreate([], BookingSetting::DEFAULTS);

        return DB::transaction(function () use ($project, $service, $start, $customer, $ipHash, $settings): array {
            BookingSetting::query()->whereKey($settings->id)->lockForUpdate()->first();
            $project->unsetRelation('bookingSettings');

            $local = $start->setTimezone($project->bookingSettingsOrDefault()->timezone);
            $slot = collect($this->grid($project, $service, $local->format('Y-m-d')))->firstWhere('start', $local->toIso8601String());
            if ($slot === null) throw new NotAnOfferedTime;
            if ($slot['left'] < 1) throw new SlotTaken;

            $token = Str::random(48);
            $booking = $project->bookings()->create([
                'booking_service_id' => $service->id,
                'service_name' => $service->name,
                'starts_at' => $local->utc(),
                'ends_at' => $local->addMinutes($service->duration_min)->utc(),
                'customer_name' => $customer['name'],
                'phone' => $customer['phone'],
                'email' => $customer['email'] ?? null,
                'note' => $customer['note'] ?? null,
                'status' => $project->bookingSettingsOrDefault()->auto_confirm ? 'confirmed' : 'pending',
                'cancel_token_hash' => self::hashToken($token),
                'ip_hash' => $ipHash,
            ]);

            return [$booking, $token];
        });
    }

    public function findByToken(string $token): ?Booking
    {
        return strlen($token) === 48 ? Booking::query()->where('cancel_token_hash', self::hashToken($token))->first() : null;
    }

    /** @throws SlotTaken when the booking has started or is no longer open */
    public function cancel(Booking $booking): void
    {
        if ($booking->status === 'cancelled') return;
        if (! $booking->canBeCancelled()) throw new SlotTaken('This booking can no longer be cancelled.');
        $booking->update(['status' => 'cancelled']);
    }

    /** "28 ธ.ค. 2569 เวลา 10:00", in the booking's site time zone. */
    public function describe(Booking $booking): string
    {
        $local = $booking->starts_at->setTimezone($booking->project->bookingSettingsOrDefault()->timezone);

        return $local->day.' '.self::THAI_MONTHS[$local->month - 1].' '.($local->year + 543).' เวลา '.$local->format('H:i');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Every start time the hours allow that day, with how many places are left at each (0 when full). */
    private function grid(LabProject $project, BookingService $service, string $date): array
    {
        $settings = $project->bookingSettingsOrDefault();
        $tz = $settings->timezone;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) return [];
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if ($day === false || $day->format('Y-m-d') !== $date) return [];

        [$first, $last] = $this->window($project);
        if ($date < $first || $date > $last) return [];
        if ($project->bookingClosures()->whereDate('date', $date)->exists()) return [];

        $hours = $project->bookingHours()->where('weekday', $day->isoWeekday())->orderBy('opens_at')->get();
        if ($hours->isEmpty()) return [];

        $earliest = CarbonImmutable::now()->addMinutes($settings->min_notice_min);
        $taken = Booking::query()
            ->where('lab_project_id', $project->id)
            ->holding()
            ->when(! $settings->shared_schedule, fn ($query) => $query->where('booking_service_id', $service->id))
            ->where('starts_at', '<', $day->addDay()->utc())
            ->where('ends_at', '>', $day->utc())
            ->get(['starts_at', 'ends_at']);

        $step = max(5, $settings->slot_interval_min);
        $slots = [];
        foreach ($hours as $hour) {
            $opens = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$hour->opensAt(), $tz);
            $closes = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$hour->closesAt(), $tz);
            for ($at = $opens; $at->addMinutes($service->duration_min) <= $closes; $at = $at->addMinutes($step)) {
                if ($at < $earliest) continue;
                $ends = $at->addMinutes($service->duration_min);
                $used = $taken->filter(fn (Booking $b) => $b->starts_at < $ends && $b->ends_at > $at)->count();
                $slots[$at->format('H:i')] = ['time' => $at->format('H:i'), 'start' => $at->toIso8601String(), 'left' => max(0, $service->capacity - $used)];
            }
        }
        ksort($slots);

        return array_values($slots);
    }
}
