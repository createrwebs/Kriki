<?php

namespace App\Lab\Booking;

use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\LabProject;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Deposits for bookings, paid through the site's Stripe account (the one the shop page holds).
 * Only Stripe's signed webhook confirms a booking; an unpaid one lets its time go when its hold runs out.
 */
final class BookingDeposits
{
    public function __construct(private readonly BookingCalendar $calendar) {}

    /**
     * @throws DepositNotDue when there is nothing to pay
     * @throws RuntimeException when Stripe refuses or cannot be reached
     */
    public function startCheckout(Booking $booking, string $returnUrl): string
    {
        $settings = $booking->project->shopSettingsOrDefault();
        if ($booking->status !== 'awaiting_deposit' || $booking->deposit_status !== 'due' || ! $settings->acceptsStripe()
            || ($booking->deposit_due_at && $booking->deposit_due_at->isPast())) {
            throw new DepositNotDue;
        }

        $back = $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?');
        $local = $booking->starts_at->setTimezone($booking->project->bookingSettingsOrDefault()->timezone);
        $payload = [
            'mode' => 'payment',
            'payment_method_types' => ['card', 'promptpay'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'thb',
                    'unit_amount' => $booking->deposit_satang,
                    'product_data' => ['name' => 'มัดจำ '.$booking->service_name.' '.$local->format('j/n/Y H:i').' · '.$booking->project->title],
                ],
            ]],
            'client_reference_id' => 'booking-'.$booking->id,
            'metadata' => ['krikkit_project' => $booking->project->uuid, 'krikkit_kind' => 'booking'],
            'success_url' => $back.'krikkit_deposit=paid',
            'cancel_url' => $back.'krikkit_deposit=unpaid',
        ];
        if (filled($booking->email)) $payload['customer_email'] = $booking->email;
        if ($booking->deposit_due_at && $booking->deposit_due_at->diffInMinutes(now(), true) >= 31) {
            $payload['expires_at'] = $booking->deposit_due_at->getTimestamp();
        }

        try {
            $response = Http::withToken((string) $settings->stripe_secret_key)->asForm()->acceptJson()->timeout(20)
                ->post('https://api.stripe.com/v1/checkout/sessions', $payload);
        } catch (ConnectionException $error) {
            throw new RuntimeException('Stripe could not be reached.', 0, $error);
        }
        $id = (string) $response->json('id');
        $url = (string) $response->json('url');
        if (! $response->successful() || $id === '' || ! str_starts_with($url, 'https://checkout.stripe.com/')) {
            Log::warning('Booking deposit checkout failed', ['project' => $booking->project->uuid, 'booking' => $booking->id, 'status' => $response->status()]);
            throw new RuntimeException('Stripe did not open a checkout page.');
        }
        $booking->update(['deposit_session' => $id]);

        return $url;
    }

    /** Applies a signed Stripe event for a deposit. Returns false when the session is not one of this site's deposits. */
    public function handle(LabProject $project, string $type, array $session): bool
    {
        $confirmed = DB::transaction(function () use ($project, $type, $session): ?Booking {
            $booking = $project->bookings()->where('deposit_session', (string) $session['id'])->lockForUpdate()->first();
            if (! $booking) return null;
            if ($booking->deposit_status !== 'due') return null; // A replay, or already settled.

            if ($type === 'checkout.session.async_payment_failed') {
                $booking->update(['deposit_status' => 'failed']);

                return null;
            }
            if (($session['payment_status'] ?? null) !== 'paid') return null;
            if ((int) ($session['amount_total'] ?? -1) !== $booking->deposit_satang || strtolower((string) ($session['currency'] ?? '')) !== 'thb') {
                $booking->update(['deposit_status' => 'mismatch', 'deposit_paid_at' => now()]);

                return null;
            }
            if ($booking->status !== 'awaiting_deposit' || ($booking->deposit_due_at && $booking->deposit_due_at->isPast())) {
                // The hold ran out first, so someone else may have the time now: the owner refunds or rebooks by hand.
                $booking->update(['status' => 'cancelled', 'deposit_status' => 'late', 'deposit_paid_at' => now()]);

                return null;
            }
            $booking->update([
                'deposit_status' => 'paid',
                'deposit_paid_at' => now(),
                'status' => $project->bookingSettingsOrDefault()->auto_confirm ? 'confirmed' : 'pending',
            ]);

            return $booking;
        });

        if ($confirmed) {
            if (filled($confirmed->email)) Mail::to($confirmed->email)->queue(new BookingConfirmedMail($confirmed, $this->calendar->manageToken($confirmed)));
            if (filled($project->user?->email)) Mail::to($project->user)->queue(new BookingReceivedMail($confirmed));
        }

        return $project->bookings()->where('deposit_session', (string) $session['id'])->exists();
    }

    /** Lets go of bookings whose deposit was not paid in time. Returns how many. */
    public function releaseUnpaid(): int
    {
        return Booking::query()->where('status', 'awaiting_deposit')->where('deposit_due_at', '<=', now())
            ->update(['status' => 'cancelled', 'deposit_status' => 'expired', 'updated_at' => now()]);
    }
}
