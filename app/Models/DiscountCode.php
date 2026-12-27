<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A code a buyer types at checkout for money off the goods. Shipping is never discounted. */
#[Fillable(['code', 'kind', 'value', 'min_subtotal_satang', 'max_uses', 'starts_at', 'ends_at', 'active'])]
class DiscountCode extends Model
{
    public const KINDS = ['percent', 'amount'];

    protected function casts(): array
    {
        return [
            'value' => 'integer', 'min_subtotal_satang' => 'integer', 'max_uses' => 'integer', 'used_count' => 'integer',
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DiscountCode $code): void {
            $code->code = self::normalize((string) $code->code);
        });
    }

    /** Codes are matched without spaces and case, so " summer 15 " and "SUMMER15" are the same code. */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', $code));
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }

    /** Money off a subtotal, never more than the subtotal itself. */
    public function discountOn(int $subtotalSatang): int
    {
        $off = $this->kind === 'percent' ? intdiv($subtotalSatang * min(100, $this->value), 100) : $this->value;

        return max(0, min($subtotalSatang, $off));
    }

    /** The owner's one-line description, such as "ลด 10%" or "ลด ฿50". */
    public function label(): string
    {
        return $this->kind === 'percent' ? 'ลด '.$this->value.'%' : 'ลด ฿'.number_format($this->value / 100, $this->value % 100 ? 2 : 0);
    }
}
