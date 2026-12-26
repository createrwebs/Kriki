<?php

namespace Tests\Feature;

use App\Lab\Booking\BookingCalendar;
use App\Livewire\Studio\Options\ProjectBookingsComponent;
use App\Mail\BookingNoticeMail;
use App\Models\BookingService;
use App\Models\BookingStaff;
use App\Models\LabProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

final class BookingStaffTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;
    private BookingService $cleaning;
    private BookingStaff $drA;
    private BookingStaff $drB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        // Monday 28 Dec 2026, 08:00 in Bangkok.
        $this->travelTo(CarbonImmutable::parse('2026-12-28 01:00:00'));
        Mail::fake();
        $this->withHeaders(['Origin' => app(\App\Lab\Publish\PublishedOrigin::class)->appOrigin()]);

        $this->owner = User::forceCreate(['name' => 'Dentist', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'คลินิกฟันยิ้ม', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->bookingSettings()->create(['timezone' => 'Asia/Bangkok', 'slot_interval_min' => 60, 'min_notice_min' => 60, 'max_days_ahead' => 60, 'shared_schedule' => true, 'auto_confirm' => true]);
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            $this->project->bookingHours()->create(['weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        }
        $this->cleaning = $this->project->bookingServices()->create(['name' => 'ขูดหินปูน', 'duration_min' => 60, 'capacity' => 1, 'active' => true]);
        $this->drA = $this->project->bookingStaff()->create(['name' => 'หมอเอ', 'active' => true]);
        $this->drB = $this->project->bookingStaff()->create(['name' => 'หมอบี', 'active' => true]);
    }

    public function test_two_dentists_can_each_take_the_same_hour(): void
    {
        $first = $this->book('2026-12-29T10:00', $this->drA->id)->assertCreated();
        $second = $this->book('2026-12-29T10:00')->assertCreated();
        $this->book('2026-12-29T10:00')->assertStatus(409);

        $this->assertSame('หมอเอ', $first->json('booking.staff'));
        $this->assertSame('หมอบี', $second->json('booking.staff'));
    }

    public function test_a_chosen_dentist_who_is_busy_cannot_be_booked_twice(): void
    {
        $this->book('2026-12-29T10:00', $this->drA->id)->assertCreated();

        $this->book('2026-12-29T10:00', $this->drA->id)->assertStatus(409);
        $this->assertNotContains('10:00', $this->times('2026-12-29', $this->drA->id));
        $this->assertContains('10:00', $this->times('2026-12-29', $this->drB->id));
        $this->assertContains('10:00', $this->times('2026-12-29'));
    }

    public function test_a_dentist_with_their_own_hours_is_offered_only_then(): void
    {
        $this->drB->hours()->create(['lab_project_id' => $this->project->id, 'weekday' => 2, 'opens_at' => '13:00', 'closes_at' => '17:00']);

        $this->assertSame([], $this->times('2026-12-28', $this->drB->id), 'Monday is not one of their days');
        $this->assertSame(['13:00', '14:00', '15:00', '16:00'], $this->times('2026-12-29', $this->drB->id));
        $this->assertContains('09:00', $this->times('2026-12-29', $this->drA->id), 'others keep the clinic hours');
    }

    public function test_only_staff_who_do_a_service_are_offered_for_it(): void
    {
        $braces = $this->project->bookingServices()->create(['name' => 'จัดฟัน', 'duration_min' => 60, 'capacity' => 1, 'active' => true]);
        $this->drA->services()->attach($this->cleaning);
        $this->drB->services()->attach([$braces->id, $this->cleaning->id]);

        $services = collect($this->getJson($this->api('services'))->assertOk()->json('services'))->keyBy('name');

        $this->assertSame(['หมอบี'], array_column($services['จัดฟัน']['staff'], 'name'));
        $this->assertSame(['หมอเอ', 'หมอบี'], array_column($services['ขูดหินปูน']['staff'], 'name'));
        $this->postJson($this->api(), $this->payload('2026-12-29T10:00', $this->drA->id, $braces->id))->assertUnprocessable()->assertJsonValidationErrors('staff');
    }

    public function test_a_saturday_only_stylist_opens_saturday_on_the_calendar(): void
    {
        $this->drB->hours()->create(['lab_project_id' => $this->project->id, 'weekday' => 6, 'opens_at' => '10:00', 'closes_at' => '14:00']);

        $this->assertSame([1, 2, 3, 4, 5, 6], $this->getJson($this->api('services'))->json('open_weekdays'));
        $this->assertSame(['10:00', '11:00', '12:00', '13:00'], $this->times('2027-01-02'));
    }

    public function test_a_site_without_staff_books_as_before(): void
    {
        $this->project->bookingStaff()->delete();

        $this->book('2026-12-29T10:00')->assertCreated()->assertJsonPath('booking.staff', null);
        $this->book('2026-12-29T10:00')->assertStatus(409);
        $this->assertSame([], $this->getJson($this->api('services'))->json('services.0.staff'));
    }

    public function test_a_dentist_who_is_off_is_not_offered(): void
    {
        $this->drA->update(['active' => false]);

        $this->assertSame(['หมอบี'], array_column($this->getJson($this->api('services'))->json('services.0.staff'), 'name'));
        $this->book('2026-12-29T10:00', $this->drA->id)->assertUnprocessable()->assertJsonValidationErrors('staff');
    }

    public function test_moving_a_booking_keeps_its_dentist(): void
    {
        $this->book('2026-12-29T10:00', $this->drA->id)->assertCreated();
        $this->book('2026-12-29T11:00', $this->drA->id)->assertCreated();
        $booking = $this->project->bookings()->where('starts_at', CarbonImmutable::parse('2026-12-29 10:00', 'Asia/Bangkok')->utc())->sole();

        $this->expectException(\App\Lab\Booking\SlotTaken::class);
        app(BookingCalendar::class)->move($booking, CarbonImmutable::parse('2026-12-29 11:00', 'Asia/Bangkok'));
    }

    public function test_the_owner_adds_a_stylist_with_their_services_and_own_hours(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(ProjectBookingsComponent::class, ['project' => $this->project])
            ->set('tab', 'setup')
            ->set('staffForm', ['name' => 'หมอซี', 'services' => [$this->cleaning->id], 'own_hours' => true])
            ->set('staffHours.3', [['opens_at' => '10:00', 'closes_at' => '14:00']])
            ->call('saveStaff')
            ->assertHasNoErrors();

        $drC = $this->project->bookingStaff()->where('name', 'หมอซี')->sole();
        $this->assertSame([$this->cleaning->id], $drC->services()->pluck('booking_services.id')->all());
        $this->assertSame([3], $drC->hours()->pluck('weekday')->all());
        $this->assertSame(5, $this->project->bookingHours()->count(), 'the clinic hours stay as they were');
    }

    public function test_emails_and_the_booking_desk_name_the_dentist(): void
    {
        $this->book('2026-12-29T10:00', $this->drB->id)->assertCreated();
        $booking = $this->project->bookings()->sole();

        $this->assertStringContainsString('หมอบี', (new BookingNoticeMail($booking, 'reminder'))->render());
        $this->actingAs($this->owner);
        Livewire::test(ProjectBookingsComponent::class, ['project' => $this->project])->set('weekStart', '2026-12-28')->assertSee('หมอบี');
    }

    private function book(string $start, ?int $staff = null)
    {
        return $this->postJson($this->api(), $this->payload($start, $staff));
    }

    private function payload(string $start, ?int $staff = null, ?int $service = null): array
    {
        return array_filter(['service' => $service ?? $this->cleaning->id, 'start' => $start, 'name' => 'นก', 'phone' => '0812345678', 'email' => 'nok@example.test', 'staff' => $staff], fn ($v) => $v !== null);
    }

    private function times(string $date, ?int $staff = null): array
    {
        $query = 'service='.$this->cleaning->id.'&date='.$date.($staff ? '&staff='.$staff : '');

        return array_column($this->getJson($this->api('slots').'?'.$query)->assertOk()->json('slots'), 'time');
    }

    private function api(string $path = ''): string
    {
        return '/api/site-bookings/'.$this->project->uuid.($path === '' ? '' : '/'.$path);
    }
}
