<?php

namespace App\Lab\Booking;

use App\Models\Booking;
use App\Models\BookingService;
use App\Models\BookingSetting;
use App\Models\BookingStaff;
use Illuminate\Support\Collection;
use App\Models\LabProject;
use Carbon\CarbonImmutable;
use App\Mail\BookingNoticeMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Works out which times a site's visitors may book, and books them without letting two people take the last place.
 * Opening hours are in the site's own time zone; bookings are stored in UTC.
 */
final class BookingCalendar
{
    /** How long a booking whose deposit is due holds its time. */
    public const DEPOSIT_HOLD_MINUTES = 45;

    private const THAI_MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    /**
     * The times still open for this service on this date ("Y-m-d" in the site's time zone).
     *
     * @return list<array{time: string, start: string, left: int}>
     */
    public function slots(LabProject $project, BookingService $service, string $date, ?int $staffId = null): array
    {
        return array_values(array_filter($this->grid($project, $service, $date, null, $staffId), fn (array $slot) => $slot['left'] > 0));
    }

    /**
     * The people a visitor may pick for this service. Empty when the site does not list
     * staff, in which case the site's own hours and places are used as before.
     *
     * @return Collection<int, BookingStaff>
     */
    public function staffFor(LabProject $project, BookingService $service): Collection
    {
        return $project->bookingStaff()->where('active', true)->with('services:id')->get()
            ->filter(fn (BookingStaff $staff) => $staff->offers($service))->values();
    }

    public function usesStaff(LabProject $project): bool
    {
        return $project->bookingStaff()->where('active', true)->exists();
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
    public function book(LabProject $project, BookingService $service, CarbonImmutable $start, array $customer, ?string $ipHash = null, ?int $staffId = null): array
    {
        if ($service->lab_project_id !== $project->id || ! $service->active) {
            throw new InvalidArgumentException('This service cannot be booked on this site.');
        }

        $settings = $project->bookingSettings ?? $project->bookingSettings()->firstOrCreate([], BookingSetting::DEFAULTS);

        return DB::transaction(function () use ($project, $service, $start, $customer, $ipHash, $settings, $staffId): array {
            BookingSetting::query()->whereKey($settings->id)->lockForUpdate()->first();
            $project->unsetRelation('bookingSettings');

            $local = $start->setTimezone($project->bookingSettingsOrDefault()->timezone);
            $slot = collect($this->grid($project, $service, $local->format('Y-m-d'), null, $staffId))->firstWhere('start', $local->toIso8601String());
            if ($slot === null) throw new NotAnOfferedTime;
            if ($slot['left'] < 1) throw new SlotTaken;
            $staff = isset($slot['staff']) ? $this->pickStaff($project, $slot['staff'], $local) : null;
            // A deposit is asked for only when the site can take it through Stripe; until it is paid the time is held, not kept.
            $deposit = $service->deposit_satang > 0 && $project->shopSettingsOrDefault()->acceptsStripe() ? $service->deposit_satang : null;

            $booking = $project->bookings()->create([
                'booking_service_id' => $service->id,
                'booking_staff_id' => $staff?->id,
                'service_name' => $service->name,
                'staff_name' => $staff?->name,
                'starts_at' => $local->utc(),
                'ends_at' => $local->addMinutes($service->duration_min)->utc(),
                'customer_name' => $customer['name'],
                'phone' => $customer['phone'],
                'email' => $customer['email'] ?? null,
                'note' => $customer['note'] ?? null,
                'status' => $deposit ? 'awaiting_deposit' : ($project->bookingSettingsOrDefault()->auto_confirm ? 'confirmed' : 'pending'),
                'deposit_satang' => $deposit,
                'deposit_status' => $deposit ? 'due' : null,
                'deposit_due_at' => $deposit ? now()->addMinutes(self::DEPOSIT_HOLD_MINUTES) : null,
                // Replaced below by the booking's lasting token, which needs the new id.
                'cancel_token_hash' => self::hashToken(Str::random(48)),
                'ip_hash' => $ipHash,
            ]);

            return [$booking, $this->manageToken($booking)];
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

    /**
     * The token in the customer's cancel link. It is worked out from the booking, so every
     * mail can carry a link that works; only its hash is stored. Bookings made before this
     * change get the lasting token the first time a mail needs it.
     */
    public function manageToken(Booking $booking): string
    {
        $token = substr(hash_hmac('sha256', 'booking-manage:'.$booking->getKey(), (string) config('app.key')), 0, 48);
        if (! hash_equals((string) $booking->cancel_token_hash, self::hashToken($token))) {
            $booking->forceFill(['cancel_token_hash' => self::hashToken($token)])->save();
        }

        return $token;
    }

    /**
     * The owner changes a booking's status. The customer hears when it is confirmed or cancelled;
     * marking a visit as attended or missed tells nobody.
     */
    public function changeStatus(Booking $booking, string $status): void
    {
        if (! in_array($status, Booking::STATUSES, true)) {
            throw new InvalidArgumentException('Unknown booking status.');
        }
        $before = $booking->status;
        if ($before === $status) return;
        $booking->update(['status' => $status]);

        $kind = match (true) {
            $status === 'confirmed' && $before === 'pending' => 'confirmed',
            $status === 'cancelled' && $booking->starts_at->isFuture() => 'cancelled',
            default => null,
        };
        if ($kind !== null && $booking->email) {
            Mail::to($booking->email)->queue(new BookingNoticeMail($booking->fresh(), $kind));
        }
    }

    /**
     * Moves a booking to another time the service offers. The booking's own old time does not
     * count against it, so it can move half an hour later over itself.
     *
     * @throws NotAnOfferedTime when $start is not one of the times this service offers that day
     * @throws SlotTaken when someone else holds that time
     */
    public function move(Booking $booking, CarbonImmutable $start): void
    {
        $project = $booking->project;
        $service = $booking->service;
        if ($service === null || ! in_array($booking->status, ['pending', 'confirmed'], true)) {
            throw new InvalidArgumentException('This booking cannot be moved.');
        }
        $settings = $project->bookingSettings ?? $project->bookingSettings()->firstOrCreate([], BookingSetting::DEFAULTS);

        DB::transaction(function () use ($booking, $project, $service, $start, $settings): void {
            BookingSetting::query()->whereKey($settings->id)->lockForUpdate()->first();
            $project->unsetRelation('bookingSettings');
            $local = $start->setTimezone($project->bookingSettingsOrDefault()->timezone);
            $slot = collect($this->grid($project, $service, $local->format('Y-m-d'), $booking->id, $booking->booking_staff_id))->firstWhere('start', $local->toIso8601String());
            if ($slot === null) throw new NotAnOfferedTime;
            if ($slot['left'] < 1) throw new SlotTaken;
            $booking->update([
                'starts_at' => $local->utc(),
                'ends_at' => $local->addMinutes($service->duration_min)->utc(),
                'reminded_at' => null,
            ]);
        });

        if ($booking->email) {
            Mail::to($booking->email)->queue(new BookingNoticeMail($booking->fresh(), 'moved'));
        }
    }

    /** Open times for moving this booking: like slots(), but its own time stays free. */
    public function slotsForMove(Booking $booking, string $date): array
    {
        if ($booking->service === null) return [];

        return array_values(array_filter($this->grid($booking->project, $booking->service, $date, $booking->id, $booking->booking_staff_id), fn (array $slot) => $slot['left'] > 0));
    }

    /**
     * Sends the day-before reminder to confirmed bookings: from 8:00 on the day before, in the
     * site's time zone, and never later than an hour before the visit. Each booking gets one.
     */
    public function sendReminders(): int
    {
        $sent = 0;
        Booking::query()
            ->with(['project.bookingSettings'])
            ->where('status', 'confirmed')
            ->whereNull('reminded_at')
            ->whereNotNull('email')
            ->where('starts_at', '>', now()->addHour())
            ->where('starts_at', '<', now()->addHours(48))
            ->orderBy('id')
            ->each(function (Booking $booking) use (&$sent): void {
                $settings = $booking->project?->bookingSettingsOrDefault();
                if ($settings === null || ! $settings->send_reminders) return;
                $nowLocal = CarbonImmutable::now($settings->timezone);
                $dayBefore = $booking->starts_at->setTimezone($settings->timezone)->startOfDay()->subDay();
                if ($nowLocal < $dayBefore->setTime(8, 0)) return;
                $claimed = Booking::query()->whereKey($booking->id)->whereNull('reminded_at')->update(['reminded_at' => now()]);
                if ($claimed !== 1) return;
                Mail::to($booking->email)->queue(new BookingNoticeMail($booking->fresh(), 'reminder'));
                $sent++;
            });

        return $sent;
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

    /** Of the people free at a time, the one with the fewest bookings that day, so work spreads evenly. */
    private function pickStaff(LabProject $project, array $freeIds, CarbonImmutable $local): BookingStaff
    {
        $day = $local->startOfDay();
        $counts = Booking::query()->whereIn('booking_staff_id', $freeIds)->holding()
            ->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())
            ->selectRaw('booking_staff_id, count(*) as n')->groupBy('booking_staff_id')->pluck('n', 'booking_staff_id');
        $id = collect($freeIds)->sortBy(fn (int $id) => [(int) ($counts[$id] ?? 0), array_search($id, $freeIds, true)])->first();

        return $project->bookingStaff()->whereKey($id)->firstOrFail();
    }

    /**
     * Every start time the hours allow that day, with how many places are left at each (0 when full).
     * When the site lists staff, each person keeps their own calendar and hours, and each time also
     * says which people are free then.
     */
    private function grid(LabProject $project, BookingService $service, string $date, ?int $ignoreBookingId = null, ?int $staffId = null): array
    {
        $settings = $project->bookingSettingsOrDefault();
        $tz = $settings->timezone;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) return [];
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if ($day === false || $day->format('Y-m-d') !== $date) return [];

        [$first, $last] = $this->window($project);
        if ($date < $first || $date > $last) return [];
        if ($project->bookingClosures()->whereDate('date', $date)->exists()) return [];

        $earliest = CarbonImmutable::now()->addMinutes($settings->min_notice_min);
        $holding = fn () => Booking::query()
            ->where('lab_project_id', $project->id)
            ->holding()
            ->when($ignoreBookingId !== null, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->where('starts_at', '<', $day->addDay()->utc())
            ->where('ends_at', '>', $day->utc());

        if (! $this->usesStaff($project)) {
            $hours = $project->bookingHours()->where('weekday', $day->isoWeekday())->orderBy('opens_at')->get();
            $taken = $holding()->when(! $settings->shared_schedule, fn ($query) => $query->where('booking_service_id', $service->id))->get(['starts_at', 'ends_at']);
            $slots = [];
            foreach ($this->times($hours, $date, $tz, $service, $settings, $earliest) as [$at, $ends]) {
                $used = $taken->filter(fn (Booking $b) => $b->starts_at < $ends && $b->ends_at > $at)->count();
                $slots[$at->format('H:i')] = ['time' => $at->format('H:i'), 'start' => $at->toIso8601String(), 'left' => max(0, $service->capacity - $used)];
            }
            ksort($slots);

            return array_values($slots);
        }

        $people = $this->staffFor($project, $service);
        if ($staffId !== null) $people = $people->where('id', $staffId)->values();
        if ($people->isEmpty()) return [];

        $siteHours = $project->bookingHours()->where('weekday', $day->isoWeekday())->orderBy('opens_at')->get();
        $taken = $holding()->whereIn('booking_staff_id', $people->modelKeys())->get(['booking_staff_id', 'starts_at', 'ends_at'])->groupBy('booking_staff_id');
        $slots = [];
        foreach ($people as $person) {
            $hours = $person->hours()->exists()
                ? $person->hours()->where('weekday', $day->isoWeekday())->orderBy('opens_at')->get()
                : $siteHours;
            $theirs = $taken->get($person->id, collect());
            foreach ($this->times($hours, $date, $tz, $service, $settings, $earliest) as [$at, $ends]) {
                $key = $at->format('H:i');
                $slots[$key] ??= ['time' => $key, 'start' => $at->toIso8601String(), 'left' => 0, 'staff' => []];
                $left = max(0, $service->capacity - $theirs->filter(fn (Booking $b) => $b->starts_at < $ends && $b->ends_at > $at)->count());
                if ($left > 0) {
                    $slots[$key]['left'] += $left;
                    $slots[$key]['staff'][] = $person->id;
                }
            }
        }
        ksort($slots);

        return array_values($slots);
    }

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> start and end of each time the hours allow */
    private function times($hours, string $date, string $tz, BookingService $service, BookingSetting $settings, CarbonImmutable $earliest): array
    {
        $step = max(5, $settings->slot_interval_min);
        $times = [];
        foreach ($hours as $hour) {
            $opens = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$hour->opensAt(), $tz);
            $closes = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$hour->closesAt(), $tz);
            for ($at = $opens; $at->addMinutes($service->duration_min) <= $closes; $at = $at->addMinutes($step)) {
                if ($at < $earliest) continue;
                $times[] = [$at, $at->addMinutes($service->duration_min)];
            }
        }

        return $times;
    }

    private const DAY_NAMES = [1 => 'จันทร์', 2 => 'อังคาร', 3 => 'พุธ', 4 => 'พฤหัสบดี', 5 => 'ศุกร์', 6 => 'เสาร์', 7 => 'อาทิตย์'];

    /**
     * The site's opening hours in words, so the footer says the same hours that bookings use,
     * e.g. "จันทร์–ศุกร์ 09:00–17:00 · เสาร์ 10:00–14:00". Null when no hours are set.
     */
    public function hoursText(LabProject $project): ?string
    {
        $byDay = $project->bookingHours()->orderBy('weekday')->orderBy('opens_at')->get()
            ->groupBy('weekday')
            ->map(fn ($periods) => $periods->map(fn ($p) => $p->opensAt().'–'.$p->closesAt())->implode(', '));
        if ($byDay->isEmpty()) return null;

        $groups = [];
        foreach (range(1, 7) as $day) {
            if (! isset($byDay[$day])) continue;
            $groups[$byDay[$day]][] = $day;
        }
        $parts = [];
        foreach ($groups as $times => $days) {
            $runs = [];
            foreach ($days as $day) {
                $last = array_key_last($runs);
                if ($last !== null && end($runs[$last]) === $day - 1) $runs[$last][] = $day; else $runs[] = [$day];
            }
            $names = array_map(fn ($run) => count($run) === 1 ? self::DAY_NAMES[$run[0]] : self::DAY_NAMES[$run[0]].'–'.self::DAY_NAMES[end($run)], $runs);
            $parts[] = implode(', ', $names).' '.$times;
        }

        return implode(' · ', $parts);
    }
}
