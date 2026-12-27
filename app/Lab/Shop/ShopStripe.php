<?php

namespace App\Lab\Shop;

use App\Lab\Booking\BookingDeposits;
use App\Models\LabProject;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Payments\Drivers\StripeGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Card and PromptPay payments for a Builder site's shop, through the shop owner's own Stripe account.
 * The buyer pays on Stripe Checkout; Stripe's signed webhook, not the buyer's return, marks the order paid.
 */
final class ShopStripe
{
    public function __construct(private readonly ShopOrders $orders, private readonly StripeGateway $gateway, private readonly BookingDeposits $deposits) {}

    /**
     * Opens a Checkout session for the order's exact total and returns the address to send the buyer to.
     *
     * @throws OrderStateError when the order is not waiting for payment or the shop takes no Stripe payments
     * @throws RuntimeException when Stripe refuses
     */
    public function startCheckout(Order $order, string $returnUrl): string
    {
        $settings = $order->project->shopSettingsOrDefault();
        if (! $settings->acceptsStripe()) throw new OrderStateError('This shop does not take card payments.');
        if ($order->status !== 'awaiting_payment') throw new OrderStateError('This order is not waiting for payment.');

        $back = $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?');
        $payload = [
            'mode' => 'payment',
            'payment_method_types' => ['card', 'promptpay'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'thb',
                    'unit_amount' => $order->total_satang,
                    'product_data' => ['name' => 'คำสั่งซื้อ '.$order->number.' · '.$order->project->title],
                ],
            ]],
            'client_reference_id' => $order->number,
            'metadata' => ['krikkit_project' => $order->project->uuid, 'krikkit_order' => $order->number],
            'success_url' => $back.'krikkit_paid='.$order->number,
            'cancel_url' => $back.'krikkit_unpaid='.$order->number,
        ];
        if (filled($order->customer['email'] ?? null)) $payload['customer_email'] = $order->customer['email'];
        // Stripe keeps a session open for 30 minutes to 24 hours; never past the time the shop holds the stock.
        if ($order->expires_at && $order->expires_at->diffInMinutes(now(), true) >= 31) {
            $payload['expires_at'] = min($order->expires_at->getTimestamp(), now()->addHours(23)->getTimestamp());
        }

        try {
            $response = Http::withToken((string) $settings->stripe_secret_key)->asForm()->acceptJson()->timeout(20)
                ->post('https://api.stripe.com/v1/checkout/sessions', $payload);
        } catch (ConnectionException $error) {
            Log::warning('Site shop could not reach Stripe', ['project' => $order->project->uuid, 'order' => $order->number]);
            throw new RuntimeException('Stripe could not be reached.', 0, $error);
        }
        $id = (string) $response->json('id');
        $url = (string) $response->json('url');
        if (! $response->successful() || $id === '' || ! str_starts_with($url, 'https://checkout.stripe.com/')) {
            Log::warning('Site shop Stripe checkout failed', ['project' => $order->project->uuid, 'order' => $order->number, 'status' => $response->status(), 'error' => $response->json('error.code')]);
            throw new RuntimeException('Stripe did not open a checkout page.');
        }

        $order->payments()->create(['method' => 'stripe', 'amount_satang' => $order->total_satang, 'status' => 'pending', 'provider_ref' => $id]);

        return $url;
    }

    /** False when the request did not come from the owner's Stripe account. */
    public function signatureValid(LabProject $project, string $payload, string $header): bool
    {
        return $this->gateway->signatureValid($payload, $header, (string) $project->shopSettingsOrDefault()->stripe_webhook_secret);
    }

    /** Applies one signed event. Replays and events for other sessions change nothing. */
    public function handle(LabProject $project, array $event): void
    {
        $type = (string) ($event['type'] ?? '');
        $session = $event['data']['object'] ?? [];
        if (! in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed'], true)) return;
        if (($session['object'] ?? null) !== 'checkout.session' || ! filled($session['id'] ?? null)) return;
        // The same Stripe account takes booking deposits; those sessions say so in their metadata.
        if (($session['metadata']['krikkit_kind'] ?? null) === 'booking') {
            $this->deposits->handle($project, $type, $session);

            return;
        }

        $paidOrder = DB::transaction(function () use ($project, $type, $session): ?Order {
            $payment = OrderPayment::query()->where('method', 'stripe')->where('provider_ref', (string) $session['id'])
                ->whereHas('order', fn ($q) => $q->where('lab_project_id', $project->id))
                ->lockForUpdate()->first();
            if (! $payment || $payment->status !== 'pending') return null;
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            if ($type === 'checkout.session.async_payment_failed') {
                $payment->update(['status' => 'failed', 'raw' => ['event' => $type]]);

                return null;
            }
            if (($session['payment_status'] ?? null) !== 'paid') return null; // PromptPay: the money comes with a later event.

            if ((int) ($session['amount_total'] ?? -1) !== $payment->amount_satang || strtolower((string) ($session['currency'] ?? '')) !== 'thb') {
                $payment->update(['status' => 'mismatch', 'raw' => ['event' => $type, 'amount_total' => $session['amount_total'] ?? null, 'currency' => $session['currency'] ?? null]]);

                return null;
            }
            if ($order->status !== 'awaiting_payment') {
                // The order was cancelled or expired before the money came: the owner refunds or restores it by hand.
                $payment->update(['status' => 'paid_late', 'reviewed_at' => now(), 'raw' => ['event' => $type]]);

                return null;
            }
            $payment->update(['status' => 'paid', 'reviewed_at' => now(), 'raw' => ['event' => $type]]);

            return $order;
        });

        if ($paidOrder) $this->orders->markPaid($paidOrder);
    }

    /**
     * Checks a secret key with Stripe and returns the account's display name.
     *
     * @throws RuntimeException with Stripe's own reason
     */
    public function accountName(string $secretKey): string
    {
        try {
            $response = Http::withToken($secretKey)->acceptJson()->timeout(15)->get('https://api.stripe.com/v1/account');
        } catch (ConnectionException $error) {
            throw new RuntimeException('Stripe could not be reached. Try again in a moment.', 0, $error);
        }
        if (! $response->successful()) throw new RuntimeException((string) ($response->json('error.message') ?? 'Stripe refused this key.'));

        return (string) ($response->json('settings.dashboard.display_name') ?: $response->json('business_profile.name') ?: $response->json('id'));
    }
}
