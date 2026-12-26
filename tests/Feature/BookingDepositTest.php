<?php

namespace Tests\Feature;

use App\Lab\Booking\BookingCalendar;
use App\Lab\Publish\PublishedOrigin;
use App\Livewire\Studio\Options\ProjectBookingsComponent;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\LabProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class BookingDepositTest extends TestCase
{
    use RefreshDatabase;

    private const HOOK = 'whsec_testsigningsecret0123456789';

    private User $owner;
    private LabProject $project;
    private BookingService $braces;
    private BookingService $checkup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        Mail::fake();
        // The return address must be a real web address on the site, so the app needs one (CI leaves APP_URL empty).
        config(['app.url' => 'https://app.krikkit.test']);
        $this->travelTo(CarbonImmutable::parse('2026-12-28 01:00:00'));
        $this->withHeaders(['Origin' => $this->origin()]);

        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'คลินิกจัดฟัน', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->bookingSettings()->create(['timezone' => 'Asia/Bangkok', 'slot_interval_min' => 60, 'min_notice_min' => 60, 'max_days_ahead' => 60, 'shared_schedule' => true, 'auto_confirm' => true]);
        foreach ([1, 2, 3, 4, 5] as $weekday) $this->project->bookingHours()->create(['weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        $this->project->shopSettings()->create(['stripe_enabled' => true, 'stripe_secret_key' => 'sk_test_51abcdefghijklmnopqrstuvwxyz0123456789', 'stripe_webhook_secret' => self::HOOK]);
        $this->braces = $this->project->bookingServices()->create(['name' => 'ปรึกษาจัดฟัน', 'duration_min' => 60, 'capacity' => 1, 'active' => true, 'deposit_satang' => 50000]);
        $this->checkup = $this->project->bookingServices()->create(['name' => 'ตรวจฟัน', 'duration_min' => 60, 'capacity' => 1, 'active' => true]);
    }

    public function test_a_service_with_a_deposit_holds_the_time_until_it_is_paid(): void
    {
        $this->getJson($this->api('services'))->assertOk()
            ->assertJsonPath('services.0.deposit', 500)
            ->assertJsonPath('services.1.deposit', null);

        $response = $this->book('2026-12-29T10:00:00+07:00')->assertCreated()
            ->assertJsonPath('booking.status', 'awaiting_deposit')
            ->assertJsonPath('booking.deposit', 500);
        $this->assertSame(48, strlen($response->json('booking.token')));
        $booking = Booking::sole();
        $this->assertSame([50000, 'due'], [$booking->deposit_satang, $booking->deposit_status]);
        $this->assertSame('2026-12-28 01:45:00', $booking->deposit_due_at->format('Y-m-d H:i:s'));
        Mail::assertNothingQueued();

        // The time is held for someone else while the deposit is due.
        $this->book('2026-12-29T10:00:00+07:00')->assertStatus(409);

        // Once the hold runs out, the time opens again and the unpaid booking is let go.
        $this->travel(46)->minutes();
        $this->assertContains('10:00', $this->times('2026-12-29'));
        Artisan::call('bookings:release-unpaid');
        $this->assertSame(['cancelled', 'expired'], [$booking->fresh()->status, $booking->fresh()->deposit_status]);
    }

    public function test_the_customer_is_sent_to_stripe_for_the_deposit(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_dep', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_dep'])]);
        $token = $this->book('2026-12-29T10:00:00+07:00')->json('booking.token');

        $this->postJson($this->api('deposit'), ['token' => $token, 'return_url' => $this->origin().'/booking'])
            ->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_test_dep');

        Http::assertSent(fn (HttpRequest $request) => $request->data()['line_items'][0]['price_data']['unit_amount'] === 50000
            && $request->data()['metadata']['krikkit_kind'] === 'booking'
            && $request->data()['payment_method_types'] === ['card', 'promptpay']
            && str_starts_with($request->data()['success_url'], $this->origin().'/booking?krikkit_deposit=paid'));
        $this->assertSame('cs_test_dep', Booking::sole()->deposit_session);

        $this->postJson($this->api('deposit'), ['token' => str_repeat('x', 48), 'return_url' => $this->origin().'/booking'])->assertNotFound();
    }

    public function test_a_paid_deposit_confirms_the_booking_and_sends_the_emails(): void
    {
        $booking = $this->heldBooking();

        $this->hook('checkout.session.completed', 'paid', 50000)->assertOk();
        $this->hook('checkout.session.completed', 'paid', 50000)->assertOk();

        $booking->refresh();
        $this->assertSame(['confirmed', 'paid'], [$booking->status, $booking->deposit_status]);
        Mail::assertQueued(BookingConfirmedMail::class, 1);
        Mail::assertQueued(BookingReceivedMail::class, 1);
        $this->getJson($this->api('booking').'?token='.app(BookingCalendar::class)->manageToken($booking))->assertOk()
            ->assertJsonPath('booking.status', 'confirmed')->assertJsonPath('booking.deposit_status', 'paid');
    }

    public function test_promptpay_waits_and_a_late_or_wrong_payment_does_not_confirm(): void
    {
        $booking = $this->heldBooking();
        $this->hook('checkout.session.completed', 'unpaid', 50000)->assertOk();
        $this->assertSame('awaiting_deposit', $booking->fresh()->status);

        $this->hook('checkout.session.async_payment_succeeded', 'paid', 100)->assertOk();
        $this->assertSame(['awaiting_deposit', 'mismatch'], [$booking->fresh()->status, $booking->fresh()->deposit_status]);

        $late = $this->heldBooking('2026-12-30T10:00:00+07:00', 'cs_test_late');
        $this->travel(50)->minutes();
        $this->hook('checkout.session.completed', 'paid', 50000, 'cs_test_late')->assertOk();
        $this->assertSame(['cancelled', 'late'], [$late->fresh()->status, $late->fresh()->deposit_status]);
    }

    public function test_without_stripe_a_deposit_service_books_as_before(): void
    {
        $this->project->shopSettings()->update(['stripe_enabled' => false]);

        $this->getJson($this->api('services'))->assertJsonPath('services.0.deposit', null);
        $this->book('2026-12-29T10:00:00+07:00')->assertCreated()->assertJsonPath('booking.status', 'confirmed');
        Mail::assertQueued(BookingConfirmedMail::class, 1);
    }

    public function test_the_owner_sets_a_deposit_on_a_service(): void
    {
        Livewire::actingAs($this->owner)->test(ProjectBookingsComponent::class, ['project' => $this->project])
            ->call('editService', $this->checkup->id)
            ->set('serviceForm.deposit', '300')
            ->call('saveService')
            ->assertHasNoErrors();

        $this->assertSame(30000, $this->checkup->fresh()->deposit_satang);
    }

    private function heldBooking(string $start = '2026-12-29T10:00:00+07:00', string $session = 'cs_test_dep'): Booking
    {
        $this->book($start)->assertCreated();
        $booking = Booking::query()->latest('id')->first();
        $booking->update(['deposit_session' => $session]);

        return $booking;
    }

    private function hook(string $type, string $status, int $amount, string $session = 'cs_test_dep')
    {
        $payload = json_encode(['id' => 'evt_'.Str::random(8), 'type' => $type, 'data' => ['object' => [
            'id' => $session, 'object' => 'checkout.session', 'payment_status' => $status, 'amount_total' => $amount, 'currency' => 'thb',
            'metadata' => ['krikkit_kind' => 'booking'],
        ]]]);
        $t = time();

        return $this->call('POST', '/api/site-stripe/'.$this->project->uuid.'/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, self::HOOK), 'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function book(string $start)
    {
        return $this->postJson($this->api(), ['service' => $this->braces->id, 'start' => $start, 'name' => 'นก', 'phone' => '0812345678', 'email' => 'nok@example.test']);
    }

    private function times(string $date): array
    {
        return array_column($this->getJson($this->api('slots').'?service='.$this->braces->id.'&date='.$date)->assertOk()->json('slots'), 'time');
    }

    private function api(string $path = ''): string
    {
        return '/api/site-bookings/'.$this->project->uuid.($path === '' ? '' : '/'.$path);
    }

    private function origin(): string
    {
        return app(PublishedOrigin::class)->appOrigin();
    }
}
