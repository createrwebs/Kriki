<?php

namespace App\Lab\Shop;

use App\Mail\LowStockMail;
use App\Mail\OrderPaidMail;
use App\Mail\OrderShippedMail;
use App\Mail\PaymentSlipReceivedMail;
use App\Models\DiscountCode;
use App\Models\LabProject;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Places, cancels and moves orders for a Builder site's shop.
 * Stock is held when an order is placed (product rows are locked while it is counted)
 * and given back when the order is cancelled or expires unpaid.
 */
final class ShopOrders
{
    private const NUMBER_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly ShopDiscounts $discounts) {}

    /**
     * What a cart would cost, with a code if one is typed. Checks stock and choices loosely: placing the order checks them for real.
     *
     * @param  list<array{product: int, qty: int}>  $items
     * @return array{subtotal: int, discount: int, shipping: int, total: int, code: ?string, label: ?string}
     *
     * @throws ValidationException
     */
    public function quote(LabProject $project, array $items, ?string $code): array
    {
        $ids = array_values(array_unique(array_map(fn (array $item) => (int) $item['product'], $items)));
        $prices = Product::query()->where('lab_project_id', $project->id)->where('active', true)->whereIn('id', $ids)->pluck('price_satang', 'id');
        $subtotal = 0;
        foreach ($items as $index => $item) {
            if (! $prices->has((int) $item['product'])) throw ValidationException::withMessages(["items.$index.product" => 'สินค้านี้ไม่มีขายแล้ว']);
            $subtotal += $prices[(int) $item['product']] * (int) $item['qty'];
        }
        $discountCode = filled($code) ? $this->discounts->usable($project, (string) $code, $subtotal) : null;
        $discount = $discountCode?->discountOn($subtotal) ?? 0;
        $shipping = $project->shopSettingsOrDefault()->shippingFor($subtotal - $discount);

        return ['subtotal' => $subtotal, 'discount' => $discount, 'shipping' => $shipping, 'total' => $subtotal - $discount + $shipping, 'code' => $discountCode?->code, 'label' => $discountCode?->label()];
    }

    /**
     * @param  list<array{product: int, qty: int, choice?: ?string}>  $items
     * @param  array{name: string, phone: string, email?: ?string}  $customer
     * @return array{0: Order, 1: string, 2: bool} the order, the buyer's access token, and whether it is new
     *
     * @throws ShopClosed|OutOfStock|ValidationException
     */
    public function place(LabProject $project, array $items, array $customer, string $address, ?string $note, string $idempotencyKey, ?string $ipHash = null, ?string $code = null): array
    {
        $token = $this->tokenFor($project, $idempotencyKey);
        $existing = $project->orders()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) return [$existing, $token, false];

        $settings = $project->shopSettingsOrDefault();
        if (! $settings->accept_orders) throw new ShopClosed;

        try {
            $order = DB::transaction(function () use ($project, $items, $customer, $address, $note, $idempotencyKey, $ipHash, $settings, $token, $code): Order {
                $ids = array_values(array_unique(array_map(fn (array $item) => (int) $item['product'], $items)));
                $products = Product::query()->where('lab_project_id', $project->id)->whereIn('id', $ids)
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $lines = [];
                $wanted = [];
                $wantedChoice = [];
                foreach ($items as $index => $item) {
                    $product = $products->get((int) $item['product']);
                    if (! $product || ! $product->active) {
                        throw ValidationException::withMessages(["items.$index.product" => 'สินค้านี้ไม่มีขายแล้ว']);
                    }
                    $choice = isset($item['choice']) && $item['choice'] !== '' ? (string) $item['choice'] : null;
                    $choices = $product->choices();
                    if ($choices !== [] && ! in_array($choice, $choices, true)) {
                        throw ValidationException::withMessages(["items.$index.choice" => 'กรุณาเลือก '.($product->optionNames() ?: 'ตัวเลือก').' ของ '.$product->name]);
                    }
                    if ($choices === []) $choice = null;
                    $wanted[$product->id] = ($wanted[$product->id] ?? 0) + (int) $item['qty'];
                    if ($product->tracksChoices()) {
                        $wantedChoice[$product->id][$choice] = ($wantedChoice[$product->id][$choice] ?? 0) + (int) $item['qty'];
                    }
                    $lines[] = [$product, $choice, (int) $item['qty']];
                }

                foreach ($wanted as $productId => $qty) {
                    $product = $products[$productId];
                    if ($product->tracksChoices()) {
                        foreach ($wantedChoice[$productId] as $choice => $choiceQty) {
                            $left = $product->leftFor((string) $choice);
                            if ($left < $choiceQty) throw new OutOfStock($product->name.' ('.$choice.')', $left);
                        }
                    } elseif ($product->stock !== null && $product->stock < $qty) {
                        throw new OutOfStock($product->name, $product->stock);
                    }
                }

                $subtotal = array_sum(array_map(fn (array $line) => $line[0]->price_satang * $line[2], $lines));
                // The code's row stays locked until the order is saved, so its last use goes to one buyer only.
                $discountCode = filled($code) ? $this->discounts->usable($project, (string) $code, $subtotal, lock: true) : null;
                $discount = $discountCode?->discountOn($subtotal) ?? 0;
                $shipping = $settings->shippingFor($subtotal - $discount);

                $low = [];
                $line = $settings->low_stock_at;
                foreach ($wanted as $productId => $qty) {
                    $product = $products[$productId];
                    if ($product->tracksChoices()) {
                        // Each choice counts on its own: take from each, and tell the owner about each one that runs low.
                        $counts = $product->choiceStockView();
                        foreach ($wantedChoice[$productId] as $choice => $choiceQty) {
                            $before = $counts[(string) $choice];
                            $counts[(string) $choice] = $before - $choiceQty;
                            if ($line !== null && $before > $line && $before - $choiceQty <= $line) {
                                $low[] = ['name' => $product->name.' ('.$choice.')', 'left' => $before - $choiceQty];
                            }
                        }
                        $product->setChoiceStock($counts);
                        $product->save();
                        continue;
                    }
                    if ($product->stock === null) continue;
                    Product::query()->whereKey($productId)->decrement('stock', $qty);
                    // Tell the owner once, on the order that takes stock from above the line to at or below it.
                    if ($line !== null && $product->stock > $line && $product->stock - $qty <= $line) {
                        $low[] = ['name' => $product->name, 'left' => $product->stock - $qty];
                    }
                }
                if ($low !== []) {
                    DB::afterCommit(function () use ($project, $low): void {
                        if (filled($project->user?->email)) Mail::to($project->user)->queue(new LowStockMail($project, $low));
                    });
                }
                if ($discountCode) DiscountCode::query()->whereKey($discountCode->id)->increment('used_count');
                $order = $project->orders()->create([
                    'number' => $this->freshNumber($project),
                    'status' => 'awaiting_payment',
                    'subtotal_satang' => $subtotal,
                    'shipping_satang' => $shipping,
                    'discount_code_id' => $discountCode?->id,
                    'discount_code' => $discountCode?->code,
                    'discount_satang' => $discount,
                    'total_satang' => $subtotal - $discount + $shipping,
                    'customer' => ['name' => $customer['name'], 'phone' => $customer['phone'], 'email' => $customer['email'] ?? null],
                    'shipping_address' => $address,
                    'note' => $note,
                    'idempotency_key' => $idempotencyKey,
                    'access_token_hash' => hash('sha256', $token),
                    'expires_at' => now()->addHours(max(1, $settings->order_hold_hours)),
                    'ip_hash' => $ipHash,
                ]);
                foreach ($lines as [$product, $choice, $qty]) {
                    $order->items()->create(['product_id' => $product->id, 'name' => $product->name, 'choice' => $choice, 'unit_price_satang' => $product->price_satang, 'qty' => $qty]);
                }

                return $order;
            });
        } catch (QueryException $error) {
            // A second request with the same key raced this one: answer with the order the first one made.
            $existing = $project->orders()->where('idempotency_key', $idempotencyKey)->first();
            if (! $existing) throw $error;

            return [$existing, $token, false];
        }

        return [$order, $token, true];
    }

    public function findForBuyer(LabProject $project, string $number, string $token): ?Order
    {
        if (strlen($token) !== 40) return null;
        $order = $project->orders()->where('number', strtoupper($number))->first();

        return $order && hash_equals($order->access_token_hash, hash('sha256', $token)) ? $order : null;
    }

    public function markPaid(Order $order): void
    {
        $this->move($order, ['awaiting_payment'], fn (Order $o) => ['status' => 'paid', 'paid_at' => now(), 'expires_at' => null]);
        $this->tellBuyer($order, new OrderPaidMail($order));
    }

    public function markShipped(Order $order, ?string $tracking): void
    {
        $this->move($order, ['paid'], fn (Order $o) => ['status' => 'shipped', 'shipped_at' => now(), 'tracking_number' => filled($tracking) ? trim((string) $tracking) : null]);
        $this->tellBuyer($order, new OrderShippedMail($order));
    }

    /**
     * Keeps a buyer's transfer slip for the owner to check. One slip at a time.
     *
     * @throws OrderStateError when the order is not waiting for payment or a slip is already waiting
     */
    public function submitSlip(Order $order, UploadedFile $slip): OrderPayment
    {
        $path = $slip->store('shop-slips/'.$order->project->uuid, 'local');
        try {
            $payment = DB::transaction(function () use ($order, $path): OrderPayment {
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'awaiting_payment') throw new OrderStateError('This order is not waiting for payment.');
                if ($locked->payments()->where('status', 'pending_review')->exists()) throw new OrderStateError('A slip is already waiting for review.');

                return $locked->payments()->create(['method' => 'promptpay_slip', 'amount_satang' => $locked->total_satang, 'status' => 'pending_review', 'slip_path' => $path]);
            });
        } catch (\Throwable $error) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            throw $error;
        }

        $owner = $order->project->user;
        if (filled($owner?->email)) Mail::to($owner)->queue(new PaymentSlipReceivedMail($order));
        $order->unsetRelation('payments');

        return $payment;
    }

    public function acceptSlip(OrderPayment $payment, User $reviewer): void
    {
        $this->review($payment, $reviewer, 'accepted');
        $this->markPaid($payment->order);
    }

    public function rejectSlip(OrderPayment $payment, User $reviewer): void
    {
        $this->review($payment, $reviewer, 'rejected');
    }

    /** Cancels an order that has not been shipped and gives its stock back. */
    public function cancel(Order $order, string $reason = 'owner'): void
    {
        DB::transaction(function () use ($order, $reason): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['awaiting_payment', 'paid'], true)) throw new OrderStateError('This order can no longer be cancelled.');
            // Products are locked in id order, as placing an order does, so the two never wait on each other.
            foreach ($locked->items->whereNotNull('product_id')->sortBy('product_id') as $item) {
                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                if (! $product) continue;
                if ($product->tracksChoices()) {
                    // A choice the owner has since taken off the product has nowhere to go back to.
                    $counts = $product->choiceStockView();
                    if ($item->choice === null || ! array_key_exists($item->choice, $counts)) continue;
                    $counts[$item->choice] += $item->qty;
                    $product->setChoiceStock($counts);
                    $product->save();
                } elseif ($product->stock !== null) {
                    Product::query()->whereKey($product->id)->increment('stock', $item->qty);
                }
            }
            // An unpaid order that never went through gives its code's use back.
            if ($locked->status === 'awaiting_payment' && $locked->discount_code_id) {
                DiscountCode::query()->whereKey($locked->discount_code_id)->where('used_count', '>', 0)->decrement('used_count');
            }
            $locked->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'expires_at' => null]);
        });
        $order->refresh();
    }

    /** Cancels unpaid orders whose hold time has passed. Returns how many. */
    public function expireDue(): int
    {
        $count = 0;
        Order::query()->where('status', 'awaiting_payment')->where('expires_at', '<=', now())
            ->whereDoesntHave('payments', fn ($query) => $query->where('status', 'pending_review'))
            ->orderBy('id')
            ->each(function (Order $order) use (&$count): void {
                try {
                    $this->cancel($order, 'expired');
                    $count++;
                } catch (OrderStateError) {
                    // Paid or cancelled in the meantime.
                }
            });

        return $count;
    }

    private function review(OrderPayment $payment, User $reviewer, string $status): void
    {
        DB::transaction(function () use ($payment, $reviewer, $status): void {
            $locked = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_review') throw new OrderStateError('This slip has already been checked.');
            $locked->update(['status' => $status, 'reviewed_at' => now(), 'reviewed_by' => $reviewer->id]);
        });
        $payment->refresh();
    }

    private function tellBuyer(Order $order, \Illuminate\Mail\Mailable $mail): void
    {
        $email = $order->customer['email'] ?? null;
        if (filled($email)) Mail::to($email)->queue($mail);
    }

    private function move(Order $order, array $from, \Closure $changes): void
    {
        DB::transaction(function () use ($order, $from, $changes): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true)) throw new OrderStateError('This order cannot move to that status now.');
            $locked->update($changes($locked));
        });
        $order->refresh();
    }

    /** The same key always gives the same token, so a buyer who sends twice gets the same answer both times. */
    private function tokenFor(LabProject $project, string $idempotencyKey): string
    {
        return substr(hash_hmac('sha256', 'shop-order|'.$project->uuid.'|'.$idempotencyKey, (string) config('app.key')), 0, 40);
    }

    private function freshNumber(LabProject $project): string
    {
        do {
            $number = '';
            for ($i = 0; $i < 8; $i++) $number .= self::NUMBER_ALPHABET[random_int(0, strlen(self::NUMBER_ALPHABET) - 1)];
        } while ($project->orders()->where('number', $number)->exists());

        return $number;
    }
}
