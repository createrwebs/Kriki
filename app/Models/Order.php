<?php

namespace App\Models;

use App\Lab\Modules\PromptPayQr;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A buyer's order on a Builder site. Prices are copied onto its items when it is placed. */
#[Fillable(['number', 'status', 'subtotal_satang', 'shipping_satang', 'discount_code_id', 'discount_code', 'discount_satang', 'total_satang', 'customer', 'shipping_address', 'note', 'idempotency_key', 'access_token_hash', 'expires_at', 'paid_at', 'shipped_at', 'tracking_number', 'cancel_reason', 'ip_hash'])]
class Order extends Model
{
    public const STATUSES = ['awaiting_payment', 'paid', 'shipped', 'cancelled'];

    protected $hidden = ['access_token_hash', 'ip_hash', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'customer' => 'array', 'subtotal_satang' => 'integer', 'shipping_satang' => 'integer', 'discount_satang' => 'integer', 'total_satang' => 'integer',
            'expires_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime', 'shipped_at' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->orderBy('id');
    }

    public function latestPayment(): ?OrderPayment
    {
        return $this->payments->last();
    }

    /** What the site's buyer may see about their order, with how to pay when the shop takes PromptPay. */
    public function publicView(?ShopSetting $settings = null): array
    {
        return [
            'number' => $this->number,
            'status' => $this->status,
            'subtotal' => $this->subtotal_satang / 100,
            'discount' => $this->discount_satang / 100,
            'discount_code' => $this->discount_code,
            'shipping' => $this->shipping_satang / 100,
            'total' => $this->total_satang / 100,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'tracking_number' => $this->tracking_number,
            'items' => $this->items->map(fn (OrderItem $item) => [
                'name' => $item->name, 'choice' => $item->choice, 'qty' => $item->qty, 'unit_price' => $item->unit_price_satang / 100,
            ])->all(),
            'stripe' => $this->status === 'awaiting_payment' && (bool) $settings?->acceptsStripe(),
            'payment' => $settings?->acceptsPromptPay() ? [
                'method' => 'promptpay',
                'amount' => $this->total_satang / 100,
                'account_name' => $settings->promptpay_name,
                'account' => PromptPayQr::maskRecipient($settings->promptpay_type, $settings->promptpay_id),
                'qr' => $this->status === 'awaiting_payment' && $this->total_satang >= 100
                    ? 'data:image/svg+xml;base64,'.base64_encode(PromptPayQr::svg(PromptPayQr::payload($settings->promptpay_type, $settings->promptpay_id, $this->total_satang)))
                    : null,
                'slip' => $this->latestPayment()?->status,
            ] : null,
        ];
    }
}
