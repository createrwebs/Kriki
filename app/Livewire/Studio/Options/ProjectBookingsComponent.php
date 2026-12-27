<?php

namespace App\Livewire\Studio\Options;

use App\Lab\Booking\BookingCalendar;
use App\Lab\Booking\NotAnOfferedTime;
use App\Lab\Booking\SlotTaken;
use App\Lab\LabProjectAccess;
use App\Livewire\Studio\Traits\HasStudioChrome;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\BookingSetting;
use App\Models\LabProject;
use App\Support\Seo\PageSeo;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The site owner's booking desk for one Builder site: the week's bookings, and the services, hours and rules behind them. */
#[Layout('components.layouts.app')]
class ProjectBookingsComponent extends Component
{
    use HasStudioChrome;

    public const INTERVALS = [10, 15, 20, 30, 45, 60, 90, 120];
    public const TIMEZONES = ['Asia/Bangkok', 'Asia/Ho_Chi_Minh', 'Asia/Jakarta', 'Asia/Kuala_Lumpur', 'Asia/Singapore', 'Asia/Manila', 'Asia/Tokyo', 'Asia/Dubai', 'Europe/London', 'UTC'];

    public LabProject $project;

    #[Url]
    public string $tab = 'schedule';

    #[Url(as: 'week')]
    public string $weekStart = '';

    public array $serviceForm = [];
    public ?int $editingServiceId = null;
    /** @var array<int, list<array{opens_at: string, closes_at: string}>> ISO weekday => periods */
    public array $hours = [];
    public array $closureForm = ['date' => '', 'note' => ''];
    public array $settingsForm = [];
    /** The person being added or edited: name, the services they offer (none = all), and whether they keep their own hours. */
    public array $staffForm = ['name' => '', 'services' => [], 'own_hours' => false];
    public ?int $editingStaffId = null;
    /** @var array<int, list<array{opens_at: string, closes_at: string}>> that person's own hours, ISO weekday => periods */
    public array $staffHours = [];

    public function mount(LabProject $project, PageSeo $seo): void
    {
        $this->authorizeOwner($project);
        $this->project = $project;
        $seo->page(['title' => __('studio.Bookings'), 'index' => false, 'follow' => false]);

        $this->resetServiceForm();
        $this->loadHours();
        $settings = $project->bookingSettingsOrDefault();
        $this->settingsForm = $settings->only(array_keys(BookingSetting::DEFAULTS));
        $this->staffHours = array_fill_keys(range(1, 7), []);
        if (! $this->validWeek($this->weekStart)) {
            $this->weekStart = CarbonImmutable::now($settings->timezone)->startOfWeek()->format('Y-m-d');
        }
    }

    public function showWeek(int $offset): void
    {
        $base = $offset === 0 ? CarbonImmutable::now($this->timezone()) : CarbonImmutable::parse($this->weekStart);
        $this->weekStart = $base->startOfWeek()->addWeeks($offset === 0 ? 0 : $offset)->format('Y-m-d');
    }

    public function setStatus(int $bookingId, string $status): void
    {
        $this->authorizeOwner($this->project);
        abort_unless(in_array($status, Booking::STATUSES, true), 422);
        app(BookingCalendar::class)->changeStatus($this->project->bookings()->findOrFail($bookingId), $status);
    }

    public ?int $movingId = null;
    public string $moveDate = '';

    public function startMove(int $bookingId): void
    {
        $this->authorizeOwner($this->project);
        $booking = $this->project->bookings()->findOrFail($bookingId);
        $this->movingId = $booking->id;
        $this->moveDate = $booking->starts_at->setTimezone($this->timezone())->format('Y-m-d');
        $this->resetValidation('move');
    }

    public function cancelMove(): void
    {
        $this->movingId = null;
        $this->moveDate = '';
        $this->resetValidation('move');
    }

    public function moveTo(string $start): void
    {
        $this->authorizeOwner($this->project);
        $booking = $this->project->bookings()->findOrFail($this->movingId);
        try {
            app(BookingCalendar::class)->move($booking, CarbonImmutable::parse($start));
        } catch (SlotTaken) {
            $this->addError('move', __('studio.Someone has just taken that time. Pick another.'));

            return;
        } catch (NotAnOfferedTime|\InvalidArgumentException|\Carbon\Exceptions\InvalidFormatException) {
            $this->addError('move', __('studio.That time is not open. Pick one of the times shown.'));

            return;
        }
        $this->cancelMove();
        $this->dispatch('booking-moved');
    }

    public function saveService(): void
    {
        $this->authorizeOwner($this->project);
        $data = $this->validate([
            'serviceForm.name' => ['required', 'string', 'max:120'],
            'serviceForm.description' => ['nullable', 'string', 'max:500'],
            'serviceForm.duration_min' => ['required', 'integer', 'min:5', 'max:720'],
            'serviceForm.price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'serviceForm.deposit' => ['nullable', 'numeric', 'min:10', 'max:1000000'],
            'serviceForm.capacity' => ['required', 'integer', 'min:1', 'max:50'],
        ], attributes: [
            'serviceForm.name' => __('studio.Service name'), 'serviceForm.duration_min' => __('studio.Length (minutes)'),
            'serviceForm.price' => __('studio.Price (baht)'), 'serviceForm.capacity' => __('studio.People at one time'),
            'serviceForm.deposit' => __('studio.Deposit (baht)'),
        ])['serviceForm'];

        $values = [
            'name' => trim($data['name']),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'duration_min' => (int) $data['duration_min'],
            'price_satang' => ($data['price'] ?? '') === '' || $data['price'] === null ? null : (int) round(((float) $data['price']) * 100),
            'capacity' => (int) $data['capacity'],
            'deposit_satang' => ($data['deposit'] ?? '') === '' || $data['deposit'] === null ? null : (int) round(((float) $data['deposit']) * 100),
        ];
        if ($this->editingServiceId) {
            $this->project->bookingServices()->findOrFail($this->editingServiceId)->update($values);
        } else {
            $this->project->bookingServices()->create([...$values, 'active' => true, 'sort' => (int) $this->project->bookingServices()->max('sort') + 1]);
        }
        $this->resetServiceForm();
    }

    public function editService(int $serviceId): void
    {
        $service = $this->project->bookingServices()->findOrFail($serviceId);
        $this->editingServiceId = $service->id;
        $this->serviceForm = [
            'name' => $service->name, 'description' => $service->description ?? '', 'duration_min' => $service->duration_min,
            'price' => $service->price_satang === null ? '' : rtrim(rtrim(number_format($service->price_satang / 100, 2, '.', ''), '0'), '.'),
            'capacity' => $service->capacity,
            'deposit' => $service->deposit_satang === null ? '' : rtrim(rtrim(number_format($service->deposit_satang / 100, 2, '.', ''), '0'), '.'),
        ];
    }

    public function cancelEditService(): void
    {
        $this->resetServiceForm();
    }

    public function toggleService(int $serviceId): void
    {
        $this->authorizeOwner($this->project);
        $service = $this->project->bookingServices()->findOrFail($serviceId);
        $service->update(['active' => ! $service->active]);
    }

    public function deleteService(int $serviceId): void
    {
        $this->authorizeOwner($this->project);
        $this->project->bookingServices()->findOrFail($serviceId)->delete();
        if ($this->editingServiceId === $serviceId) $this->resetServiceForm();
    }

    public function addPeriod(int $weekday): void
    {
        abort_unless($weekday >= 1 && $weekday <= 7, 422);
        $last = end($this->hours[$weekday]) ?: null;
        $this->hours[$weekday][] = $last ? ['opens_at' => $last['closes_at'], 'closes_at' => '17:00'] : ['opens_at' => '09:00', 'closes_at' => '17:00'];
    }

    public function removePeriod(int $weekday, int $index): void
    {
        unset($this->hours[$weekday][$index]);
        $this->hours[$weekday] = array_values($this->hours[$weekday] ?? []);
    }

    public function saveStaff(): void
    {
        $this->authorizeOwner($this->project);
        $this->resetErrorBag();
        $data = $this->validate([
            'staffForm.name' => ['required', 'string', 'max:80'],
            'staffForm.services' => ['array'],
            'staffForm.services.*' => ['integer', Rule::in($this->project->bookingServices()->pluck('id')->all())],
            'staffForm.own_hours' => ['boolean'],
        ], attributes: ['staffForm.name' => __('studio.Name')])['staffForm'];
        $ownHours = (bool) ($data['own_hours'] ?? false);
        if ($ownHours && ! $this->checkHours($this->staffHours, 'staffHours')) return;

        DB::transaction(function () use ($data, $ownHours): void {
            $staff = $this->editingStaffId
                ? $this->project->bookingStaff()->findOrFail($this->editingStaffId)
                : $this->project->bookingStaff()->create(['active' => true, 'sort' => (int) $this->project->bookingStaff()->max('sort') + 1, 'name' => trim($data['name'])]);
            $staff->update(['name' => trim($data['name'])]);
            $staff->services()->sync(array_map('intval', $data['services'] ?? []));
            $staff->hours()->delete();
            if ($ownHours) {
                foreach ($this->staffHours as $weekday => $periods) {
                    foreach ($periods as $period) {
                        $staff->hours()->create(['lab_project_id' => $this->project->id, 'weekday' => (int) $weekday, ...$period]);
                    }
                }
            }
        });
        $this->cancelEditStaff();
    }

    public function editStaff(int $staffId): void
    {
        $staff = $this->project->bookingStaff()->findOrFail($staffId);
        $this->editingStaffId = $staff->id;
        $this->staffHours = array_fill_keys(range(1, 7), []);
        foreach ($staff->hours()->orderBy('weekday')->orderBy('opens_at')->get() as $hour) {
            $this->staffHours[$hour->weekday][] = ['opens_at' => $hour->opensAt(), 'closes_at' => $hour->closesAt()];
        }
        $this->staffForm = ['name' => $staff->name, 'services' => $staff->services()->pluck('booking_services.id')->all(), 'own_hours' => $staff->hours()->exists()];
    }

    public function cancelEditStaff(): void
    {
        $this->editingStaffId = null;
        $this->staffForm = ['name' => '', 'services' => [], 'own_hours' => false];
        $this->staffHours = array_fill_keys(range(1, 7), []);
        $this->resetValidation(['staffForm.*', 'staffHours.*']);
    }

    public function toggleStaff(int $staffId): void
    {
        $this->authorizeOwner($this->project);
        $staff = $this->project->bookingStaff()->findOrFail($staffId);
        $staff->update(['active' => ! $staff->active]);
    }

    public function deleteStaff(int $staffId): void
    {
        $this->authorizeOwner($this->project);
        $this->project->bookingStaff()->findOrFail($staffId)->delete();
    }

    public function addStaffPeriod(int $weekday): void
    {
        if ($weekday < 1 || $weekday > 7 || count($this->staffHours[$weekday] ?? []) >= 4) return;
        $this->staffHours[$weekday][] = ['opens_at' => '09:00', 'closes_at' => '17:00'];
    }

    public function removeStaffPeriod(int $weekday, int $index): void
    {
        unset($this->staffHours[$weekday][$index]);
        $this->staffHours[$weekday] = array_values($this->staffHours[$weekday] ?? []);
    }

    /** Checks one week of opening periods and names each problem; true when they are fine. */
    private function checkHours(array $hours, string $field): bool
    {
        $time = ['required', 'date_format:H:i'];
        $this->validate([$field => ['array'], $field.'.*' => ['array', 'max:4'], $field.'.*.*.opens_at' => $time, $field.'.*.*.closes_at' => $time]);
        $ok = true;
        foreach ($hours as $weekday => $periods) {
            $day = (int) $weekday;
            if ((string) $day !== (string) $weekday || $day < 1 || $day > 7 || ! is_array($periods)) abort(422);
            $previousEnd = null;
            foreach (collect($periods)->sortBy('opens_at')->all() as $index => $period) {
                if ($period['closes_at'] <= $period['opens_at']) {
                    $this->addError("$field.$weekday.$index.closes_at", __('studio.Closing time must be after opening time.'));
                    $ok = false;
                } elseif ($previousEnd !== null && $period['opens_at'] < $previousEnd) {
                    $this->addError("$field.$weekday.$index.opens_at", __('studio.Opening periods on one day cannot overlap.'));
                    $ok = false;
                }
                $previousEnd = $period['closes_at'];
            }
        }

        return $ok;
    }

    public function saveHours(): void
    {
        $this->authorizeOwner($this->project);
        $this->resetErrorBag();
        $time = ['required', 'date_format:H:i'];
        $this->validate(['hours' => ['array'], 'hours.*' => ['array', 'max:4'], 'hours.*.*.opens_at' => $time, 'hours.*.*.closes_at' => $time]);

        foreach ($this->hours as $weekday => $periods) {
            $day = (int) $weekday;
            if ((string) $day !== (string) $weekday || $day < 1 || $day > 7 || ! is_array($periods)) abort(422);
            $previousEnd = null;
            foreach (collect($periods)->sortBy('opens_at')->all() as $index => $period) {
                if ($period['closes_at'] <= $period['opens_at']) {
                    $this->addError("hours.$weekday.$index.closes_at", __('studio.Closing time must be after opening time.'));
                } elseif ($previousEnd !== null && $period['opens_at'] < $previousEnd) {
                    $this->addError("hours.$weekday.$index.opens_at", __('studio.Opening periods on one day cannot overlap.'));
                }
                $previousEnd = $period['closes_at'];
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) return;

        DB::transaction(function (): void {
            $this->project->bookingHours()->delete();
            foreach ($this->hours as $weekday => $periods) {
                foreach ($periods as $period) {
                    $this->project->bookingHours()->create(['weekday' => (int) $weekday, ...$period]);
                }
            }
        });
        $this->loadHours();
        $this->dispatch('booking-hours-saved');
    }

    public function addClosure(): void
    {
        $this->authorizeOwner($this->project);
        $data = $this->validate([
            'closureForm.date' => ['required', 'date_format:Y-m-d', Rule::unique('booking_closures', 'date')->where('lab_project_id', $this->project->id)],
            'closureForm.note' => ['nullable', 'string', 'max:160'],
        ], ['closureForm.date.unique' => __('studio.This day is already closed.')], ['closureForm.date' => __('studio.Date')])['closureForm'];
        $this->project->bookingClosures()->create(['date' => $data['date'], 'note' => filled($data['note'] ?? null) ? $data['note'] : null]);
        $this->closureForm = ['date' => '', 'note' => ''];
    }

    public function removeClosure(int $closureId): void
    {
        $this->authorizeOwner($this->project);
        $this->project->bookingClosures()->findOrFail($closureId)->delete();
    }

    public function saveSettings(): void
    {
        $this->authorizeOwner($this->project);
        $data = $this->validate([
            'settingsForm.timezone' => ['required', Rule::in(self::TIMEZONES)],
            'settingsForm.slot_interval_min' => ['required', 'integer', Rule::in(self::INTERVALS)],
            'settingsForm.min_notice_min' => ['required', 'integer', 'min:0', 'max:20160'],
            'settingsForm.max_days_ahead' => ['required', 'integer', 'min:1', 'max:365'],
            'settingsForm.shared_schedule' => ['boolean'],
            'settingsForm.auto_confirm' => ['boolean'],
            'settingsForm.send_reminders' => ['boolean'],
        ])['settingsForm'];

        $this->project->bookingSettings()->updateOrCreate([], [
            ...$data,
            'shared_schedule' => (bool) ($data['shared_schedule'] ?? false),
            'auto_confirm' => (bool) ($data['auto_confirm'] ?? false),
        ]);
        $this->project->unsetRelation('bookingSettings');
        $this->dispatch('booking-settings-saved');
    }

    public function render(): View
    {
        $tz = $this->timezone();
        $week = CarbonImmutable::parse($this->weekStart, $tz)->startOfDay();
        $bookings = $this->project->bookings()
            ->where('starts_at', '>=', $week->utc())->where('starts_at', '<', $week->addWeek()->utc())
            ->orderBy('starts_at')->get()
            ->map(fn (Booking $booking) => [$booking, $booking->starts_at->setTimezone($tz)]);
        $days = collect(range(0, 6))->map(fn (int $i) => $week->addDays($i))
            ->map(fn (CarbonImmutable $day) => [
                'date' => $day,
                'bookings' => $bookings->filter(fn ($row) => $row[1]->isSameDay($day))->values(),
            ]);

        return view('livewire.studio.options.project-bookings', [
            ...$this->chromeData(),
            'days' => $days,
            'week' => $week,
            'today' => CarbonImmutable::now($tz)->format('Y-m-d'),
            'pending' => $this->project->bookings()->where('status', 'pending')->where('starts_at', '>=', now())->count(),
            'services' => $this->project->bookingServices()->get(),
            'staff' => $this->project->bookingStaff()->with('services:id,name')->withCount('hours')->get(),
            'closures' => $this->project->bookingClosures()->whereDate('date', '>=', CarbonImmutable::now($tz)->format('Y-m-d'))->orderBy('date')->get(),
            'ready' => $this->project->bookingServices()->where('active', true)->exists() && $this->project->bookingHours()->exists(),
            'weekdays' => [1 => __('studio.Monday'), 2 => __('studio.Tuesday'), 3 => __('studio.Wednesday'), 4 => __('studio.Thursday'), 5 => __('studio.Friday'), 6 => __('studio.Saturday'), 7 => __('studio.Sunday')],
            'intervals' => self::INTERVALS,
            'timezones' => self::TIMEZONES,
            'moveSlots' => $this->movingId !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $this->moveDate) === 1
                ? app(BookingCalendar::class)->slotsForMove($this->project->bookings()->findOrFail($this->movingId), $this->moveDate)
                : [],
        ]);
    }

    private function timezone(): string
    {
        return $this->project->bookingSettingsOrDefault()->timezone;
    }

    private function validWeek(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1 && CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format('Y-m-d') === $value;
    }

    private function loadHours(): void
    {
        $this->hours = array_fill_keys(range(1, 7), []);
        foreach ($this->project->bookingHours()->orderBy('weekday')->orderBy('opens_at')->get() as $hour) {
            $this->hours[$hour->weekday][] = ['opens_at' => $hour->opensAt(), 'closes_at' => $hour->closesAt()];
        }
    }

    private function resetServiceForm(): void
    {
        $this->editingServiceId = null;
        $this->serviceForm = ['name' => '', 'description' => '', 'duration_min' => 60, 'price' => '', 'deposit' => '', 'capacity' => 1];
        $this->resetValidation('serviceForm.*');
    }

    private function authorizeOwner(LabProject $project): void
    {
        try {
            LabProjectAccess::assertOwner($project, auth()->user());
        } catch (AuthorizationException) {
            abort(403);
        }
    }
}
