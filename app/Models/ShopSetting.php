<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** How one Builder site's shop charges for shipping and how long it holds stock for an unpaid order. */
#[Fillable(['shipping_fee_satang', 'free_shipping_over_satang', 'order_hold_hours', 'low_stock_at', 'accept_orders', 'promptpay_type', 'promptpay_id', 'promptpay_name'])]
class ShopSetting extends Model
{
    public const DEFAULTS = ['shipping_fee_satang' => 0, 'free_shipping_over_satang' => null, 'order_hold_hours' => 24, 'low_stock_at' => 3, 'accept_orders' => true];

    protected $attributes = ['shipping_fee_satang' => 0, 'order_hold_hours' => 24, 'low_stock_at' => 3, 'accept_orders' => true];

    protected function casts(): array
    {
        return ['shipping_fee_satang' => 'integer', 'free_shipping_over_satang' => 'integer', 'order_hold_hours' => 'integer', 'low_stock_at' => 'integer', 'accept_orders' => 'boolean'];
    }

    public function acceptsPromptPay(): bool
    {
        return filled($this->promptpay_type) && filled($this->promptpay_id);
    }

    public function shippingFor(int $subtotalSatang): int
    {
        return $this->free_shipping_over_satang !== null && $subtotalSatang >= $this->free_shipping_over_satang ? 0 : $this->shipping_fee_satang;
    }
}
