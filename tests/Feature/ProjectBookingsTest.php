<?php

namespace Tests\Feature;

use App\Lab\Booking\BookingCalendar;
use App\Livewire\Studio\Options\ProjectBookingsComponent;
use App\Models\Booking;
use App\Models\LabProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

final class ProjectBookingsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        $this->travelTo(CarbonImmutable::parse('2026-12-28 01:00:00'));

        $this->owner = User::forceCreate(['name' => 'Salon', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านทำผม', 'project_type' => 'react', 'workspace_status' => 'ready']);
    }

    public function test_the_owner_sets_up_services_hours_and_closed_days(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(ProjectBookingsComponent::class, ['project' => $this->project])
            ->set('tab', 'setup')
            ->set('serviceForm', ['name' => 'ตัดผมชาย', 'description' => 'รวมสระ', 'duration_min' => 45, 'price' => '250', 'capacity' => 1])
            ->call('saveService')
            ->assertHasNoErrors()
            ->set('hours.1', [['opens_at' => '10:00', 'closes_at' => '19:00']])
            ->set('hours.2', [['opens_at' => '10:00', 'closes_at' => '19:00']])
            ->call('saveHours')
            ->assertHasNoErrors()
            ->set('closureForm', ['date' => '2027-01-01', 'note' => 'ปีใหม่'])
            ->call('addClosure')
            ->assertHasNoErrors()
            ->set('settingsForm.slot_interval_min', 15)
            ->set('settingsForm.min_notice_min', 120)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $service = $this->project->bookingServices()->sole();
        $this->assertSame(['ตัดผมชาย', 45, 25000, 1, true], [$service->name, $service->duration_min, $service->price_satang, $service->capacity, $service->active]);
        $this->assertSame(2, $this->project->bookingHours()->count());
        $this->assertSame('2027-01-01', $this->project->bookingClosures()->sole()->date->format('Y-m-d'));
        $settings = $this->project->fresh()->bookingSettings;
        $this->assertSame(15, $settings->slot_interval_min);
        $this->assertSame(120, $settings->min_notice_min);

        $times = array_column(app(BookingCalendar::class)->slots($this->project->fresh(), $service, '2026-12-28'), 'time');
        $this->assertSame('10:00', $times[0]);
        $this->assertSame('18:15', end($times));
    }

    public function test_opening_hours_that_end_before_they_start_are_refused(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(ProjectBookingsComponent::class, ['project' => $this->project])
            ->set('hours.1', [['opens_at' => '18:00', 'closes_at' => '09:00']])
            ->call('saveHours')
            ->assertHasErrors('hours.1.0.closes_at');
        $this->assertSame(0, $this->project->bookingHours()->count());
    }

    public function test_the_owner_sees_the_week_and_marks_a_booking(): void
    {
        $service = $this->project->bookingServices()->create(['name' => 'ทำสีผม', 'duration_min' => 120, 'capacity' => 1, 'active' => true]);
        $this->project->bookingHours()->create(['weekday' => 2, 'opens_at' => '10:00', 'closes_at' => '19:00']);
        [$booking] = app(BookingCalendar::class)->book($this->project->fresh(), $service, CarbonImmutable::parse('2026-12-29 14:00', 'Asia/Bangkok'), ['name' => 'คุณแพร', 'phone' => '0899999999']);

        $this->actingAs($this->owner);
        Livewire::test(ProjectBookingsComponent::class, ['project' => $this->project])
            ->assertSee('คุณแพร')
            ->assertSee('ทำสีผม')
            ->assertSee('14:00')
            ->call('setStatus', $booking->id, 'attended')
            ->assertHasNoErrors();

        $this->assertSame('attended', $booking->fresh()->status);
        $this->assertSame(1, Booking::count());
    }

    public function test_a_booking_on_another_site_cannot_be_changed_from_here(): void
    {
        $other = LabProject::create(['user_id' => $this->owner->id, 'title' => 'อีกร้าน', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $service = $other->bookingServices()->create(['name' => 'นวด', 'duration_min' => 60, 'capacity' => 1, 'active' => true]);
        $other->bookingHours()->create(['weekday' => 2, 'opens_at' => '10:00', 'closes_at' => '19:00']);
        [$booking] = app(BookingCalendar::class)->book($other->fresh(), $service, CarbonImmutable::parse('2026-12-29 14:00', 'Asia/Bangkok'), ['name' => 'x', 'phone' => '0811111111']);

        $this->actingAs($this->owner);
        Livewire::test(ProjectBookingsComponent::class, ['project' => $this->project])
            ->call('setStatus', $booking->id, 'cancelled')
            ->assertNotFound();
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_someone_else_cannot_open_the_bookings_page(): void
    {
        $other = User::forceCreate(['name' => 'Other', 'email' => 'other@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->actingAs($other)->get('/projects/'.$this->project->uuid.'/bookings')->assertForbidden();
        $this->actingAs($this->owner)->get('/projects/'.$this->project->uuid.'/bookings')->assertOk()->assertSee(__('studio.Bookings'))->assertSee(__('studio.Schedule'));
    }
}
