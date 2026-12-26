<?php

namespace Tests\Feature;

use App\Lab\Publish\PublishedOrigin;
use App\Lab\Shop\ShopOrders;
use App\Livewire\Studio\Options\ProjectShopComponent;
use App\Mail\OrderPaidMail;
use App\Models\LabProject;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class SiteStripeTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk_test_51abcdefghijklmnopqrstuvwxyz0123456789';
    private const HOOK = 'whsec_testsigningsecret0123456789';

    private User $owner;
    private LabProject $project;
    private Product $bag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        Mail::fake();
        // The return address must be a real web address on the site, so the app needs one (CI leaves APP_URL empty).
        config(['app.url' => 'https://app.krikkit.test']);
        $this->owner = User::forceCreate(['name' => 'Shop', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านถุงผ้า', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->project->shopSettings()->create([
            'shipping_fee_satang' => 5000, 'order_hold_hours' => 24, 'accept_orders' => true,
            'stripe_enabled' => true, 'stripe_secret_key' => self::KEY, 'stripe_webhook_secret' => self::HOOK,
        ]);
        $this->bag = $this->project->products()->create(['name' => 'ถุงผ้า', 'price_satang' => 15000, 'stock' => 10, 'active' => true]);
    }

    public function test_keys_are_kept_encrypted_and_the_order_offers_card_and_promptpay(): void
    {
        $raw = DB::table('shop_settings')->first();
        $this->assertStringNotContainsString('sk_test_', (string) $raw->stripe_secret_key);
        $this->assertStringNotContainsString('whsec_', (string) $raw->stripe_webhook_secret);

        $this->order()->assertCreated()->assertJsonPath('order.stripe', true);
        $this->project->shopSettings->update(['stripe_enabled' => false]);
        $this->order()->assertCreated()->assertJsonPath('order.stripe', false);
    }

    public function test_the_buyer_is_sent_to_stripe_checkout_for_the_exact_total(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123'])]);
        [$number, $token] = $this->placed();

        $this->postJson($this->url("/orders/$number/stripe?token=$token"), ['return_url' => $this->siteOrigin().'/products'], ['Origin' => $this->siteOrigin()])
            ->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_test_123');

        Http::assertSent(function (HttpRequest $request) use ($number) {
            $data = $request->data();

            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
                && $data['mode'] === 'payment'
                && $data['line_items'][0]['price_data']['currency'] === 'thb'
                && $data['line_items'][0]['price_data']['unit_amount'] === 20000
                && $data['line_items'][0]['quantity'] === 1
                && $data['payment_method_types'] === ['card', 'promptpay']
                && $data['client_reference_id'] === $number
                && $data['metadata']['krikkit_project'] === $this->project->uuid
                && str_starts_with($data['success_url'], $this->siteOrigin().'/products?krikkit_paid='.$number)
                && str_starts_with($data['cancel_url'], $this->siteOrigin().'/products');
        });
        $payment = OrderPayment::sole();
        $this->assertSame(['stripe', 'pending', 'cs_test_123', 20000], [$payment->method, $payment->status, $payment->provider_ref, $payment->amount_satang]);
    }

    public function test_checkout_is_refused_for_a_wrong_token_another_site_a_paid_order_or_a_shop_without_stripe(): void
    {
        Http::fake();
        [$number, $token] = $this->placed();

        $this->postJson($this->url("/orders/$number/stripe?token=".str_repeat('x', 40)), ['return_url' => $this->siteOrigin().'/'], ['Origin' => $this->siteOrigin()])->assertNotFound();
        $this->postJson($this->url("/orders/$number/stripe?token=$token"), ['return_url' => 'https://evil.example/'], ['Origin' => $this->siteOrigin()])->assertStatus(422);

        $this->project->shopSettings->update(['stripe_enabled' => false]);
        $this->postJson($this->url("/orders/$number/stripe?token=$token"), ['return_url' => $this->siteOrigin().'/'], ['Origin' => $this->siteOrigin()])->assertStatus(409);

        $this->project->shopSettings->update(['stripe_enabled' => true]);
        app(ShopOrders::class)->markPaid(Order::sole());
        $this->postJson($this->url("/orders/$number/stripe?token=$token"), ['return_url' => $this->siteOrigin().'/'], ['Origin' => $this->siteOrigin()])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_the_buyer_gets_a_plain_message_when_stripe_cannot_be_reached(): void
    {
        Http::fake(['api.stripe.com/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('Could not resolve host: api.stripe.com')]);
        [$number, $token] = $this->placed();

        $this->postJson($this->url("/orders/$number/stripe?token=$token"), ['return_url' => $this->siteOrigin().'/'], ['Origin' => $this->siteOrigin()])
            ->assertStatus(502)
            ->assertJsonPath('message', 'เปิดหน้าชำระเงินไม่สำเร็จ ลองอีกครั้ง หรือโอนผ่านพร้อมเพย์แทน');
        $this->assertSame(0, OrderPayment::count());
    }

    public function test_a_signed_paid_session_marks_the_order_paid_once(): void
    {
        $order = $this->sessionedOrder();

        $this->hook($this->event('checkout.session.completed', 'cs_test_123', 'paid', 20000))->assertOk();
        $this->hook($this->event('checkout.session.completed', 'cs_test_123', 'paid', 20000))->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('paid', OrderPayment::sole()->status);
        Mail::assertQueued(OrderPaidMail::class, 1);
    }

    public function test_a_bad_signature_changes_nothing(): void
    {
        $order = $this->sessionedOrder();
        $payload = json_encode($this->event('checkout.session.completed', 'cs_test_123', 'paid', 20000));

        $this->call('POST', '/api/site-stripe/'.$this->project->uuid.'/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=deadbeef', 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        $this->assertSame('awaiting_payment', $order->fresh()->status);
    }

    public function test_promptpay_waits_for_the_async_success_event(): void
    {
        $order = $this->sessionedOrder();

        $this->hook($this->event('checkout.session.completed', 'cs_test_123', 'unpaid', 20000))->assertOk();
        $this->assertSame('awaiting_payment', $order->fresh()->status);

        $this->hook($this->event('checkout.session.async_payment_succeeded', 'cs_test_123', 'paid', 20000))->assertOk();
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_a_failed_promptpay_payment_is_noted_and_the_order_still_waits(): void
    {
        $order = $this->sessionedOrder();
        $this->hook($this->event('checkout.session.async_payment_failed', 'cs_test_123', 'unpaid', 20000))->assertOk();

        $this->assertSame(['awaiting_payment', 'failed'], [$order->fresh()->status, OrderPayment::sole()->status]);
    }

    public function test_a_wrong_amount_does_not_mark_the_order_paid(): void
    {
        $order = $this->sessionedOrder();
        $this->hook($this->event('checkout.session.completed', 'cs_test_123', 'paid', 100))->assertOk();

        $this->assertSame(['awaiting_payment', 'mismatch'], [$order->fresh()->status, OrderPayment::sole()->status]);
    }

    public function test_money_that_arrives_after_the_order_expired_is_flagged_for_the_owner(): void
    {
        $order = $this->sessionedOrder();
        app(ShopOrders::class)->cancel($order, 'expired');

        $this->hook($this->event('checkout.session.completed', 'cs_test_123', 'paid', 20000))->assertOk();

        $this->assertSame(['cancelled', 'paid_late'], [$order->fresh()->status, OrderPayment::sole()->status]);
    }

    public function test_an_unknown_session_is_ignored(): void
    {
        $this->sessionedOrder();
        $this->hook($this->event('checkout.session.completed', 'cs_test_other', 'paid', 20000))->assertOk();

        $this->assertSame('awaiting_payment', Order::sole()->status);
    }

    public function test_the_owner_saves_checks_and_removes_stripe_keys(): void
    {
        $this->project->shopSettings->update(['stripe_enabled' => false, 'stripe_secret_key' => null, 'stripe_webhook_secret' => null]);
        Http::fake(['api.stripe.com/v1/account' => Http::response(['id' => 'acct_1', 'settings' => ['dashboard' => ['display_name' => 'ร้านถุงผ้า']]])]);

        $component = Livewire::actingAs($this->owner)->test(ProjectShopComponent::class, ['project' => $this->project])
            ->set('stripeForm.secret_key', 'pk_test_wrongkind')
            ->call('saveStripe')
            ->assertHasErrors(['stripeForm.secret_key']);

        $component->set('stripeForm.secret_key', self::KEY)
            ->set('stripeForm.webhook_secret', self::HOOK)
            ->set('stripeForm.enabled', true)
            ->call('saveStripe')
            ->assertHasNoErrors()
            ->assertSet('stripeForm.secret_key', '')
            ->assertSet('stripeAccount', 'ร้านถุงผ้า');

        $settings = $this->project->shopSettingsOrDefault()->fresh();
        $this->assertSame([self::KEY, self::HOOK, true], [$settings->stripe_secret_key, $settings->stripe_webhook_secret, $settings->stripe_enabled]);

        $component->call('removeStripe');
        $settings = $settings->fresh();
        $this->assertSame([null, null, false], [$settings->stripe_secret_key, $settings->stripe_webhook_secret, $settings->stripe_enabled]);
    }

    private function sessionedOrder(): Order
    {
        [$number] = $this->placed();
        $order = Order::where('number', $number)->sole();
        $order->payments()->create(['method' => 'stripe', 'amount_satang' => 20000, 'status' => 'pending', 'provider_ref' => 'cs_test_123']);

        return $order;
    }

    private function event(string $type, string $session, string $paymentStatus, int $amount): array
    {
        return ['id' => 'evt_'.Str::random(10), 'type' => $type, 'data' => ['object' => [
            'id' => $session, 'object' => 'checkout.session', 'payment_status' => $paymentStatus,
            'amount_total' => $amount, 'currency' => 'thb', 'metadata' => ['krikkit_project' => $this->project->uuid],
        ]]];
    }

    private function hook(array $event)
    {
        $payload = json_encode($event);
        $t = time();
        $signature = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, self::HOOK);

        return $this->call('POST', '/api/site-stripe/'.$this->project->uuid.'/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    private function placed(): array
    {
        $body = $this->order()->assertCreated()->json();

        return [$body['order']['number'], $body['token']];
    }

    private function order()
    {
        return $this->postJson($this->url('/orders'), [
            'idempotency_key' => (string) Str::uuid(), 'items' => [['product' => $this->bag->id, 'qty' => 1]],
            'name' => 'สมใจ', 'phone' => '0812345678', 'email' => 'buyer@example.test', 'address' => 'กรุงเทพฯ',
        ], ['Origin' => $this->siteOrigin()]);
    }

    private function url(string $path): string
    {
        return '/api/site-shop/'.$this->project->uuid.$path;
    }

    private function siteOrigin(): string
    {
        return app(PublishedOrigin::class)->appOrigin();
    }
}
