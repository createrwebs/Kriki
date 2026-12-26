<?php

namespace Tests\Feature;

use App\Lab\Booking\BookingCalendar;
use App\Lab\Publish\PublishedOrigin;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\LabProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class SiteBookingsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;
    private BookingService $cleaning;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();

        // Monday 28 Dec 2026, 08:00 in Bangkok.
        CarbonImmutable::setTestNow('2026-12-28 01:00:00');
        $this->travelTo(CarbonImmutable::now());

        $this->owner = User::forceCreate(['name' => 'Dentist', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'คลินิกฟันยิ้ม', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->bookingSettings()->create(['timezone' => 'Asia/Bangkok', 'slot_interval_min' => 30, 'min_notice_min' => 60, 'max_days_ahead' => 60, 'shared_schedule' => true, 'auto_confirm' => true]);
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            $this->project->bookingHours()->create(['weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '12:00']);
            $this->project->bookingHours()->create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '17:00']);
        }
        $this->project->bookingClosures()->create(['date' => '2026-12-31', 'note' => 'วันสิ้นปี']);
        $this->cleaning = $this->project->bookingServices()->create(['name' => 'ขูดหินปูน', 'duration_min' => 60, 'price_satang' => 80000, 'capacity' => 1, 'active' => true]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_free_times_follow_opening_hours_service_length_and_notice(): void
    {
        $this->assertSame(
            ['09:00', '09:30', '10:00', '10:30', '11:00', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00'],
            $this->times('2026-12-28'),
        );
    }

    public function test_times_inside_the_notice_period_are_not_offered(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-28 03:10:00')); // 10:10 in Bangkok

        // 11:10 is the earliest start, and 11:30 would run past the 12:00 lunch break.
        $this->assertSame(['13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00'], $this->times('2026-12-28'));
    }

    public function test_closed_days_days_without_hours_past_days_and_days_too_far_ahead_have_no_times(): void
    {
        $this->assertSame([], $this->times('2026-12-31'), 'closure');
        $this->assertSame([], $this->times('2027-01-03'), 'Sunday has no hours');
        $this->assertSame([], $this->times('2026-12-25'), 'past');
        $this->assertSame([], $this->times('2027-03-01'), 'beyond 60 days');
        $this->assertNotSame([], $this->times('2027-02-26'), 'inside 60 days');
    }

    public function test_a_booked_time_and_the_times_that_overlap_it_are_no_longer_offered(): void
    {
        Mail::fake();
        $this->book(['start' => '2026-12-28T10:00'])->assertCreated();

        $this->assertSame(['09:00', '11:00', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00'], $this->times('2026-12-28'));
    }

    public function test_a_visitor_books_a_time_and_both_sides_are_emailed(): void
    {
        Mail::fake();

        $this->book([
            'service' => $this->cleaning->id, 'start' => '2026-12-28T10:00',
            'name' => 'สมหญิง รักดี', 'phone' => '081-234-5678', 'email' => 'somying@example.test', 'note' => 'เสียวฟันด้านซ้าย',
        ])->assertCreated()->assertJson(['ok' => true, 'booking' => ['service' => 'ขูดหินปูน', 'start' => '2026-12-28T10:00:00+07:00', 'status' => 'confirmed']]);

        $booking = Booking::sole();
        $this->assertSame('2026-12-28 03:00:00', $booking->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-28 04:00:00', $booking->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('สมหญิง รักดี', $booking->customer_name);
        $this->assertSame('ขูดหินปูน', $booking->service_name);
        $this->assertSame(64, strlen($booking->cancel_token_hash));

        Mail::assertQueued(BookingConfirmedMail::class, fn (BookingConfirmedMail $mail) => $mail->hasTo('somying@example.test') && $mail->booking->is($booking));
        Mail::assertQueued(BookingReceivedMail::class, fn (BookingReceivedMail $mail) => $mail->hasTo('owner@example.test') && $mail->booking->is($booking));

        $sent = Mail::queued(BookingConfirmedMail::class)->first();
        $html = $sent->render();
        $this->assertStringContainsString('28 ธ.ค. 2569 เวลา 10:00', $html);
        $this->assertStringContainsString(url('/bookings/cancel/'), $html);
    }

    public function test_a_time_that_is_already_full_is_refused(): void
    {
        Mail::fake();
        $this->book(['start' => '2026-12-28T10:00'])->assertCreated();
        $this->book(['start' => '2026-12-28T10:00', 'phone' => '089-000-0000'])->assertStatus(409)->assertJson(['message' => 'เวลานี้มีคนจองแล้ว กรุณาเลือกเวลาอื่น']);
        $this->book(['start' => '2026-12-28T10:30', 'phone' => '089-000-0001'])->assertStatus(409);

        $this->assertSame(1, Booking::count());
    }

    public function test_a_service_that_takes_several_people_fills_up_only_at_its_capacity(): void
    {
        Mail::fake();
        $group = $this->project->bookingServices()->create(['name' => 'คลาสดูแลฟัน', 'duration_min' => 60, 'capacity' => 2, 'active' => true]);
        $this->project->bookingSettings->update(['shared_schedule' => false]);

        $this->book(['service' => $group->id, 'start' => '2026-12-28T13:00'])->assertCreated();
        $this->assertContains('13:00', $this->times('2026-12-28', $group));
        $this->book(['service' => $group->id, 'start' => '2026-12-28T13:00', 'phone' => '089-000-0002'])->assertCreated();
        $this->assertNotContains('13:00', $this->times('2026-12-28', $group));
        $this->book(['service' => $group->id, 'start' => '2026-12-28T13:00', 'phone' => '089-000-0003'])->assertStatus(409);
    }

    public function test_with_one_shared_schedule_a_booking_blocks_every_service_at_that_time(): void
    {
        Mail::fake();
        $whitening = $this->project->bookingServices()->create(['name' => 'ฟอกสีฟัน', 'duration_min' => 30, 'capacity' => 1, 'active' => true]);
        $this->book(['start' => '2026-12-28T10:00'])->assertCreated();

        $this->assertNotContains('10:30', $this->times('2026-12-28', $whitening));

        $this->project->bookingSettings->update(['shared_schedule' => false]);
        $this->assertContains('10:30', $this->times('2026-12-28', $whitening));
    }

    public function test_a_time_that_is_not_one_of_the_offered_times_is_refused(): void
    {
        $this->book(['start' => '2026-12-28T10:10'])->assertUnprocessable()->assertJsonValidationErrors('start');
        $this->book(['start' => '2026-12-31T10:00'])->assertUnprocessable()->assertJsonValidationErrors('start');
        $this->book(['start' => 'tomorrow'])->assertUnprocessable()->assertJsonValidationErrors('start');
        $this->assertSame(0, Booking::count());
    }

    public function test_a_name_and_a_phone_number_are_required(): void
    {
        $this->book(['name' => '', 'phone' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone']);
    }

    public function test_a_service_that_is_switched_off_or_belongs_to_another_site_cannot_be_booked(): void
    {
        $this->cleaning->update(['active' => false]);
        $this->book()->assertUnprocessable()->assertJsonValidationErrors('service');

        $other = LabProject::create(['user_id' => $this->owner->id, 'title' => 'อีกร้าน', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $foreign = $other->bookingServices()->create(['name' => 'นวด', 'duration_min' => 60, 'capacity' => 1, 'active' => true]);
        $this->book(['service' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('service');
    }

    public function test_the_site_lists_its_open_services_and_free_times(): void
    {
        $this->project->bookingServices()->create(['name' => 'ปิดอยู่', 'duration_min' => 30, 'capacity' => 1, 'active' => false]);

        $this->getJson($this->url('/services'), ['Origin' => $this->appOrigin()])
            ->assertOk()
            ->assertJsonPath('services.0.name', 'ขูดหินปูน')
            ->assertJsonPath('services.0.duration_min', 60)
            ->assertJsonPath('services.0.price', 800)
            ->assertJsonCount(1, 'services')
            ->assertJsonPath('first_date', '2026-12-28')
            ->assertJsonPath('last_date', '2027-02-26')
            ->assertJsonPath('open_weekdays', [1, 2, 3, 4, 5])
            ->assertJsonPath('closed_dates', ['2026-12-31']);

        $this->getJson($this->url('/slots?service='.$this->cleaning->id.'&date=2026-12-28'), ['Origin' => $this->appOrigin()])
            ->assertOk()
            ->assertJsonPath('slots.0', ['time' => '09:00', 'start' => '2026-12-28T09:00:00+07:00', 'left' => 1])
            ->assertJsonCount(12, 'slots');
    }

    public function test_a_site_that_has_not_set_up_bookings_says_so(): void
    {
        $this->cleaning->update(['active' => false]);
        $this->getJson($this->url('/services'), ['Origin' => $this->appOrigin()])->assertNotFound()->assertJson(['message' => 'เว็บนี้ยังไม่เปิดรับจอง']);
    }

    public function test_the_site_is_told_its_opening_hours_in_words(): void
    {
        $this->getJson($this->url('/services'), ['Origin' => $this->appOrigin()])
            ->assertOk()->assertJsonPath('hours_text', 'จันทร์–ศุกร์ 09:00–12:00, 13:00–17:00');
    }

    public function test_opening_hours_in_words_group_days_that_share_hours(): void
    {
        $this->project->bookingHours()->delete();
        foreach ([1, 2, 3] as $weekday) $this->project->bookingHours()->create(['weekday' => $weekday, 'opens_at' => '10:00', 'closes_at' => '19:00']);
        $this->project->bookingHours()->create(['weekday' => 5, 'opens_at' => '10:00', 'closes_at' => '19:00']);
        $this->project->bookingHours()->create(['weekday' => 6, 'opens_at' => '10:00', 'closes_at' => '14:00']);
        $this->project->bookingHours()->create(['weekday' => 7, 'opens_at' => '10:00', 'closes_at' => '14:00']);

        $this->assertSame('จันทร์–พุธ, ศุกร์ 10:00–19:00 · เสาร์–อาทิตย์ 10:00–14:00', app(BookingCalendar::class)->hoursText($this->project));
    }

    public function test_without_opening_hours_there_is_nothing_to_say(): void
    {
        $this->project->bookingHours()->delete();

        $this->assertNull(app(BookingCalendar::class)->hoursText($this->project));
    }

    public function test_an_unknown_origin_is_refused(): void
    {
        $this->getJson($this->url('/services'), ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->book([], 'https://evil.example')->assertForbidden();
        $this->assertSame(0, Booking::count());
    }

    public function test_the_browser_preflight_is_answered_for_an_allowed_origin(): void
    {
        $this->call('OPTIONS', $this->url(), server: ['HTTP_ORIGIN' => $this->appOrigin(), 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', $this->appOrigin())
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
    }

    public function test_a_filled_honeypot_is_accepted_quietly_but_not_stored(): void
    {
        $this->book(['website' => 'http://spam.example'])->assertCreated();
        $this->assertSame(0, Booking::count());
    }

    public function test_repeated_bookings_from_one_visitor_are_slowed_down(): void
    {
        Mail::fake();
        $starts = ['09:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
        foreach (array_slice($starts, 0, 5) as $i => $time) {
            $this->book(['start' => '2026-12-28T'.$time, 'phone' => '080-000-000'.$i])->assertCreated();
        }
        $this->book(['start' => '2026-12-28T16:00', 'phone' => '080-000-0009'])->assertTooManyRequests();
    }

    public function test_the_customer_cancels_from_the_link_and_the_time_is_free_again(): void
    {
        $calendar = app(BookingCalendar::class);
        [$booking, $token] = $calendar->book($this->project, $this->cleaning, CarbonImmutable::parse('2026-12-28 10:00', 'Asia/Bangkok'), ['name' => 'ลูกค้า', 'phone' => '0812345678']);
        $this->assertNotContains('10:00', $this->times('2026-12-28'));

        $this->get('/bookings/cancel/'.$token)->assertOk()->assertSee('ขูดหินปูน')->assertSee('28 ธ.ค. 2569 เวลา 10:00')->assertSee('ยกเลิกการจอง');
        $this->post('/bookings/cancel/'.$token)->assertOk()->assertSee('ยกเลิกการจองแล้ว');

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertContains('10:00', $this->times('2026-12-28'));
        $this->post('/bookings/cancel/'.$token)->assertOk()->assertSee('ยกเลิกการจองแล้ว');
    }

    public function test_a_wrong_cancel_link_and_a_booking_that_has_started_cannot_be_cancelled(): void
    {
        $this->get('/bookings/cancel/'.str_repeat('a', 48))->assertNotFound();

        [$booking, $token] = app(BookingCalendar::class)->book($this->project, $this->cleaning, CarbonImmutable::parse('2026-12-28 10:00', 'Asia/Bangkok'), ['name' => 'ลูกค้า', 'phone' => '0812345678']);
        $this->travelTo(CarbonImmutable::parse('2026-12-28 03:30:00'));
        $this->post('/bookings/cancel/'.$token)->assertStatus(409);
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_a_site_that_asks_to_confirm_bookings_keeps_them_waiting(): void
    {
        Mail::fake();
        $this->project->bookingSettings->update(['auto_confirm' => false]);

        $this->book()->assertCreated()->assertJsonPath('booking.status', 'pending');
        $this->assertNotContains('10:00', $this->times('2026-12-28'), 'a waiting booking still holds its time');
    }

    private function times(string $date, ?BookingService $service = null): array
    {
        $slots = app(BookingCalendar::class)->slots($this->project->fresh(), $service ?? $this->cleaning, $date);

        return array_column($slots, 'time');
    }

    private function book(array $overrides = [], ?string $origin = null)
    {
        return $this->postJson($this->url(), [
            'service' => $this->cleaning->id, 'start' => '2026-12-28T10:00', 'name' => 'ลูกค้าทดสอบ', 'phone' => '0812345678', ...$overrides,
        ], ['Origin' => $origin ?? $this->appOrigin()]);
    }

    private function url(string $path = ''): string
    {
        return '/api/site-bookings/'.$this->project->uuid.$path;
    }

    private function appOrigin(): string
    {
        return app(PublishedOrigin::class)->appOrigin();
    }
}
