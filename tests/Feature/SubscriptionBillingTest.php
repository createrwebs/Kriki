<?php

namespace Tests\Feature;

use App\Entitlement\EntitlementCatalog;
use App\Entitlement\EntitlementGate;
use App\Entitlement\PlanAssigner;
use App\Finance\InvoiceStatus;
use App\Finance\SubscriptionStatus;
use App\Finance\WebhookApplyStatus;
use App\Models\EntitlementPlan;
use App\Models\Invoice;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Payments\PaymentCatalog;
use App\Payments\PaymentGatewayStore;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        $this->buyer = User::forceCreate(['name' => 'Buyer', 'email' => 'buyer@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
    }

    public function test_the_checkout_page_opens_for_a_paid_plan(): void
    {
        $this->actingAs($this->buyer)->get('/checkout/'.$this->pro()->public_id)
            ->assertOk()->assertSee('Pro');
    }

    public function test_the_checkout_page_shows_no_promptpay_details_unless_they_are_set(): void
    {
        config(['payments.promptpay.id' => null]);
        $this->useCurrency('THB');

        $this->actingAs($this->buyer)->get('/checkout/'.$this->pro()->public_id)
            ->assertOk()->assertDontSee('PromptPay');
    }

    public function test_the_checkout_page_shows_the_promptpay_details_that_are_set(): void
    {
        config(['payments.promptpay' => ['id' => '0812345678', 'name' => 'Example Shop Co.', 'note' => 'Send the slip to billing@example.test']]);
        $this->useCurrency('THB');

        $this->actingAs($this->buyer)->get('/checkout/'.$this->pro()->public_id)
            ->assertOk()->assertSee('PromptPay')->assertSee('Example Shop Co.')->assertSee('Send the slip to billing@example.test')->assertSee('<svg', false);
    }

    public function test_promptpay_is_not_offered_for_a_price_that_is_not_in_baht(): void
    {
        config(['payments.promptpay' => ['id' => '0812345678', 'name' => 'Example Shop Co.', 'note' => '']]);
        $this->useCurrency('USD');

        $this->actingAs($this->buyer)->get('/checkout/'.$this->pro()->public_id)
            ->assertOk()->assertDontSee('PromptPay');
    }

    public function test_an_expired_plan_gives_only_the_free_plan(): void
    {
        app(PlanAssigner::class)->assign($this->buyer, $this->pro(), ['status' => SubscriptionStatus::Active->value, 'ends_at' => now()->subDay()]);

        $this->assertSame('free', app(EntitlementGate::class)->planFor($this->buyer->fresh())->slug);
    }

    public function test_an_active_plan_is_kept(): void
    {
        app(PlanAssigner::class)->assign($this->buyer, $this->pro(), ['status' => SubscriptionStatus::Active->value, 'ends_at' => now()->addMonth()]);

        $this->assertSame('pro', app(EntitlementGate::class)->planFor($this->buyer->fresh())->slug);
    }

    public function test_a_paypal_approval_alone_does_not_grant_the_plan(): void
    {
        $this->paypalEvent('WH-1', 'CHECKOUT.ORDER.APPROVED', $this->paypalOrder());

        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Open, $invoice->status);
        $this->assertSame('ORDER-1', $invoice->provider_invoice_id);
        $this->assertSame('free', $this->planOf($this->buyer));
    }

    public function test_a_paypal_capture_grants_the_plan_on_the_same_invoice(): void
    {
        $this->paypalEvent('WH-1', 'CHECKOUT.ORDER.APPROVED', $this->paypalOrder());
        $this->paypalEvent('WH-2', 'PAYMENT.CAPTURE.COMPLETED', $this->paypalCapture());

        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame('CAPTURE-1', $invoice->provider_payment_id);
        $this->assertSame('pro', $this->planOf($this->buyer));
    }

    public function test_a_paypal_capture_that_arrives_first_still_grants_the_plan(): void
    {
        $this->paypalEvent('WH-2', 'PAYMENT.CAPTURE.COMPLETED', $this->paypalCapture());
        $this->paypalEvent('WH-1', 'CHECKOUT.ORDER.APPROVED', $this->paypalOrder());

        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame('pro', $this->planOf($this->buyer));
    }

    public function test_a_paypal_refund_takes_the_plan_back(): void
    {
        $this->paypalEvent('WH-1', 'CHECKOUT.ORDER.APPROVED', $this->paypalOrder());
        $this->paypalEvent('WH-2', 'PAYMENT.CAPTURE.COMPLETED', $this->paypalCapture());
        $this->paypalEvent('WH-3', 'PAYMENT.CAPTURE.REFUNDED', [
            'id' => 'REFUND-1', 'status' => 'COMPLETED', 'amount' => ['value' => '29.00', 'currency_code' => 'USD'],
            'links' => [['rel' => 'up', 'href' => 'https://api-m.sandbox.paypal.com/v2/payments/captures/CAPTURE-1']],
        ]);

        $this->assertSame(InvoiceStatus::Refunded, Invoice::sole()->status);
        $this->assertSame('free', $this->planOf($this->buyer));
    }

    public function test_a_stripe_refund_takes_the_plan_back(): void
    {
        $this->stripeEvent('evt_1', 'invoice.paid', [
            'id' => 'in_1', 'subscription' => 'sub_1', 'amount_paid' => 2900, 'currency' => 'usd', 'customer_email' => 'buyer@example.test',
            'metadata' => ['user_public_id' => $this->buyer->public_id, 'plan_slug' => 'pro', 'interval' => 'monthly'],
        ]);
        $this->assertSame('pro', $this->planOf($this->buyer));

        $this->stripeEvent('evt_2', 'charge.refunded', ['id' => 'ch_1', 'invoice' => 'in_1', 'amount_refunded' => 2900]);

        $this->assertSame(InvoiceStatus::Refunded, Invoice::sole()->status);
        $this->assertSame('free', $this->planOf($this->buyer));
    }

    public function test_a_refund_of_an_older_payment_keeps_a_newer_paid_period(): void
    {
        $meta = ['user_public_id' => $this->buyer->public_id, 'plan_slug' => 'pro', 'interval' => 'monthly'];
        $this->stripeEvent('evt_1', 'invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1', 'amount_paid' => 2900, 'currency' => 'usd', 'metadata' => $meta]);
        $this->travel(1)->month();
        $this->stripeEvent('evt_2', 'invoice.paid', ['id' => 'in_2', 'subscription' => 'sub_1', 'amount_paid' => 2900, 'currency' => 'usd', 'metadata' => $meta]);

        $this->stripeEvent('evt_3', 'charge.refunded', ['id' => 'ch_1', 'invoice' => 'in_1', 'amount_refunded' => 2900]);

        $this->assertSame('pro', $this->planOf($this->buyer));
    }

    public function test_a_webhook_that_failed_is_tried_again_when_it_is_sent_again(): void
    {
        $failed = PaymentWebhookEvent::query()->create([
            'driver' => PaymentCatalog::STRIPE, 'event_type' => 'invoice.paid', 'provider_event_id' => 'evt_retry',
            'payload' => ['data' => ['object' => ['id' => 'in_9', 'amount_paid' => 2900, 'currency' => 'usd', 'metadata' => ['user_public_id' => $this->buyer->public_id, 'plan_slug' => 'pro', 'interval' => 'monthly']]]],
            'status' => WebhookApplyStatus::Failed, 'attempts' => 1,
        ]);

        $event = app(PaymentGatewayStore::class)->recordEvent(PaymentCatalog::STRIPE, 'invoice.paid', 'evt_retry', $failed->payload);

        $this->assertSame(WebhookApplyStatus::Applied, $event->status);
        $this->assertSame(2, $event->attempts);
        $this->assertSame('pro', $this->planOf($this->buyer));
    }

    public function test_the_webhook_endpoint_asks_the_provider_to_retry_when_applying_fails(): void
    {
        app(PaymentGatewayStore::class)->save(PaymentCatalog::STRIPE, ['enabled' => true, 'webhook_secret' => 'whsec_test_local']);
        // A currency the applicator cannot read makes applying fail.
        $payload = json_encode(['id' => 'evt_broken', 'type' => 'invoice.paid', 'data' => ['object' => ['id' => 'in_x', 'amount_paid' => 2900, 'currency' => ['not' => 'a code'], 'metadata' => ['user_public_id' => $this->buyer->public_id, 'plan_slug' => 'pro']]]]);

        $this->call('POST', '/webhooks/stripe', server: ['HTTP_STRIPE_SIGNATURE' => $this->stripeSignature($payload, 'whsec_test_local'), 'CONTENT_TYPE' => 'application/json'], content: $payload)
            ->assertStatus(500);
        $this->assertSame(WebhookApplyStatus::Failed, PaymentWebhookEvent::query()->where('provider_event_id', 'evt_broken')->value('status'));
    }

    public function test_spending_credits_never_drops_the_count_below_zero(): void
    {
        $gate = app(EntitlementGate::class);
        $gate->refund($this->buyer, EntitlementCatalog::LAB_CREDITS, 5);
        $gate->consume($this->buyer, EntitlementCatalog::LAB_CREDITS, 2);
        $gate->refund($this->buyer, EntitlementCatalog::LAB_CREDITS, 10);

        $this->assertSame(0, (int) \App\Models\UsageLedger::query()->where('user_id', $this->buyer->id)->where('code', EntitlementCatalog::LAB_CREDITS)->value('consumed'));
    }

    private function useCurrency(string $code): void
    {
        app(\App\Support\Site\SiteSettings::class)->put('general', ['currency' => $code]);
        \App\Finance\Money::defaultCurrency();
    }

    private function pro(): EntitlementPlan
    {
        return EntitlementPlan::query()->where('slug', 'pro')->firstOrFail();
    }

    private function planOf(User $user): string
    {
        return app(EntitlementGate::class)->planFor($user->fresh())->slug;
    }

    private function paypalOrder(): array
    {
        return ['id' => 'ORDER-1', 'status' => 'APPROVED', 'purchase_units' => [[
            'custom_id' => $this->buyer->public_id, 'reference_id' => 'pro:monthly',
            'amount' => ['value' => '29.00', 'currency_code' => 'USD'],
        ]]];
    }

    private function paypalCapture(): array
    {
        return [
            'id' => 'CAPTURE-1', 'status' => 'COMPLETED', 'custom_id' => $this->buyer->public_id.':pro:monthly',
            'amount' => ['value' => '29.00', 'currency_code' => 'USD'],
            'supplementary_data' => ['related_ids' => ['order_id' => 'ORDER-1']],
        ];
    }

    private function paypalEvent(string $id, string $type, array $resource): PaymentWebhookEvent
    {
        return app(PaymentGatewayStore::class)->recordEvent(PaymentCatalog::PAYPAL, $type, $id, ['id' => $id, 'event_type' => $type, 'resource' => $resource]);
    }

    private function stripeEvent(string $id, string $type, array $object): PaymentWebhookEvent
    {
        return app(PaymentGatewayStore::class)->recordEvent(PaymentCatalog::STRIPE, $type, $id, ['id' => $id, 'type' => $type, 'data' => ['object' => $object]]);
    }

    private function stripeSignature(string $payload, string $secret): string
    {
        $time = time();

        return 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, $secret);
    }
}
