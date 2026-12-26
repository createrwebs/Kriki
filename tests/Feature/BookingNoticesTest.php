<?php

namespace Tests\Feature;

use App\Lab\Booking\BookingCalendar;
use App\Lab\Booking\BookingIcs;
use App\Lab\Booking\SlotTaken;
use App\Livewire\Studio\Options\ProjectBookingsComponent;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingNoticeMail;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\LabProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

final class BookingNoticesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;
    private BookingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        // Monday 28 Dec 2026, 08:00 in Bangkok.
        $this->travelTo(CarbonImmutable::parse('2026-12-28 01:00:00'));

        $this->owner = User::forceCreate(['name' => 'Dentist', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'คลินิกฟันยิ้ม', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->bookingSettings()->create(['timezone' => 'Asia/Bangkok', 'slot_interval_min' => 30, 'min_notice_min' => 60, 'max_days_ahead' => 60, 'shared_schedule' => true, 'auto_confirm' => false]);
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            $this->project->bookingHours()->create(['weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        }
        $this->service = $this->project->bookingServices()->create(['name' => 'ขูดหินปูน', 'duration_min' => 60, 'capacity' => 1, 'active' => true]);
        Mail::fake();
    }

    public function test_the_customer_hears_when_the_owner_confirms_their_booking(): void
    {
        $booking = $this->book('2026-12-29 10:00');

        $this->ownerPage()->call('setStatus', $booking->id, 'confirmed');

        $this->assertSame('confirmed', $booking->fresh()->status);
        Mail::assertQueued(BookingNoticeMail::class, fn (BookingNoticeMail $mail) => $mail->kind === 'confirmed' && $mail->hasTo('nok@example.test'));
    }

    public function test_the_customer_hears_when_the_owner_cancels(): void
    {
        $booking = $this->book('2026-12-29 10:00');

        $this->ownerPage()->call('setStatus', $booking->id, 'cancelled');

        Mail::assertQueued(BookingNoticeMail::class, fn (BookingNoticeMail $mail) => $mail->kind === 'cancelled');
    }

    public function test_marking_a_visit_sends_nothing_and_a_customer_without_email_gets_nothing(): void
    {
        $booking = $this->book('2026-12-29 10:00');
        $this->ownerPage()->call('setStatus', $booking->id, 'attended');
        $quiet = $this->book('2026-12-29 13:00', null);
        $this->ownerPage()->call('setStatus', $quiet->id, 'confirmed');

        Mail::assertNotQueued(BookingNoticeMail::class);
    }

    public function test_the_owner_moves_a_booking_to_a_free_time_and_the_customer_is_told(): void
    {
        $booking = $this->book('2026-12-29 10:00');

        $this->ownerPage()
            ->call('startMove', $booking->id)
            ->set('moveDate', '2026-12-30')
            ->call('moveTo', CarbonImmutable::parse('2026-12-30 14:00', 'Asia/Bangkok')->toIso8601String())
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertSame('2026-12-30 07:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 08:00', $booking->ends_at->format('Y-m-d H:i'));
        Mail::assertQueued(BookingNoticeMail::class, fn (BookingNoticeMail $mail) => $mail->kind === 'moved');
    }

    public function test_a_booking_can_move_half_an_hour_over_its_own_time(): void
    {
        $booking = $this->book('2026-12-29 10:00');

        app(BookingCalendar::class)->move($booking, CarbonImmutable::parse('2026-12-29 10:30', 'Asia/Bangkok'));

        $this->assertSame('03:30', $booking->fresh()->starts_at->format('H:i'));
    }

    public function test_a_booking_cannot_move_onto_someone_elses_time(): void
    {
        $booking = $this->book('2026-12-29 10:00');
        $this->book('2026-12-29 14:00', 'other@example.test');

        $this->expectException(SlotTaken::class);
        app(BookingCalendar::class)->move($booking, CarbonImmutable::parse('2026-12-29 14:00', 'Asia/Bangkok'));
    }

    public function test_a_reminder_goes_once_the_day_before_to_confirmed_bookings_only(): void
    {
        $tomorrow = $this->book('2026-12-29 10:00');
        $tomorrow->update(['status' => 'confirmed']);
        $this->book('2026-12-29 14:00', 'pending@example.test');
        $later = $this->book('2026-12-31 10:00', 'later@example.test');
        $later->update(['status' => 'confirmed']);

        $this->artisan('bookings:send-reminders')->assertSuccessful();
        $this->artisan('bookings:send-reminders')->assertSuccessful();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(BookingNoticeMail::class, fn (BookingNoticeMail $mail) => $mail->kind === 'reminder' && $mail->hasTo('nok@example.test'));
        $this->assertNotNull($tomorrow->fresh()->reminded_at);
    }

    public function test_an_owner_can_turn_reminders_off(): void
    {
        $booking = $this->book('2026-12-29 10:00');
        $booking->update(['status' => 'confirmed']);
        $this->project->bookingSettings->update(['send_reminders' => false]);

        $this->artisan('bookings:send-reminders')->assertSuccessful();

        Mail::assertNotQueued(BookingNoticeMail::class);
    }

    public function test_every_mail_carries_a_cancel_link_that_works(): void
    {
        [$booking, $token] = $this->bookWithToken('2026-12-29 10:00');

        $this->assertSame($token, app(BookingCalendar::class)->manageToken($booking->fresh()));
        $this->assertSame($booking->id, app(BookingCalendar::class)->findByToken($token)?->id);
        $html = (new BookingNoticeMail($booking->fresh(), 'moved'))->render();
        $this->assertStringContainsString('/bookings/cancel/'.$token, $html);
    }

    public function test_confirmations_come_with_a_calendar_file(): void
    {
        $booking = $this->book('2026-12-29 10:00');
        $booking->update(['status' => 'confirmed']);

        $raw = BookingIcs::for($booking->fresh());
        foreach (explode("\r\n", $raw) as $line) $this->assertLessThanOrEqual(75, strlen($line), 'calendar lines are folded at 75 bytes');
        $ics = str_replace("\r\n ", '', $raw);
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('DTSTART:20261229T030000Z', $ics);
        $this->assertStringContainsString('DTEND:20261229T040000Z', $ics);
        $this->assertStringContainsString('SUMMARY:ขูดหินปูน - คลินิกฟันยิ้ม', $ics);
        $this->assertCount(1, (new BookingNoticeMail($booking->fresh(), 'confirmed'))->attachments());
        $this->assertCount(0, (new BookingNoticeMail($booking->fresh(), 'cancelled'))->attachments());
        $this->assertStringContainsString('calendar.google.com', (new BookingNoticeMail($booking->fresh(), 'confirmed'))->render());
    }

    public function test_the_first_confirmation_also_has_the_calendar_file_when_booking_is_confirmed_straight_away(): void
    {
        $this->project->bookingSettings->update(['auto_confirm' => true]);
        [$booking, $token] = $this->bookWithToken('2026-12-29 10:00');

        $this->assertCount(1, (new BookingConfirmedMail($booking->fresh(), $token))->attachments());
    }

    private function ownerPage()
    {
        $this->actingAs($this->owner);

        return Livewire::test(ProjectBookingsComponent::class, ['project' => $this->project]);
    }

    private function book(string $local, ?string $email = 'nok@example.test'): Booking
    {
        return $this->bookWithToken($local, $email)[0];
    }

    private function bookWithToken(string $local, ?string $email = 'nok@example.test'): array
    {
        return app(BookingCalendar::class)->book($this->project->fresh(), $this->service, CarbonImmutable::parse($local, 'Asia/Bangkok'), ['name' => 'นก', 'phone' => '0812345678', 'email' => $email]);
    }
}
