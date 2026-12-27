<?php

namespace App\Lab\Shop;

use App\Models\DiscountCode;
use App\Models\LabProject;
use Illuminate\Validation\ValidationException;

/** Finds a buyer's discount code and says why it can't be used. Every refusal is a 422 on "code". */
final class ShopDiscounts
{
    /**
     * @param  bool  $lock  lock the code's row, for counting a use inside an order's transaction
     *
     * @throws ValidationException
     */
    public function usable(LabProject $project, string $typed, int $subtotalSatang, bool $lock = false): DiscountCode
    {
        $query = $project->discountCodes()->where('code', DiscountCode::normalize($typed));
        $code = ($lock ? $query->lockForUpdate() : $query)->first();

        if (! $code || ! $code->active) $this->refuse('ไม่พบโค้ดส่วนลดนี้');
        if ($code->starts_at && $code->starts_at->isFuture()) $this->refuse('โค้ดนี้ยังไม่เริ่มใช้');
        if ($code->ends_at && $code->ends_at->isPast()) $this->refuse('โค้ดนี้หมดอายุแล้ว');
        if ($code->max_uses !== null && $code->used_count >= $code->max_uses) $this->refuse('โค้ดนี้ถูกใช้ครบแล้ว');
        if ($code->min_subtotal_satang !== null && $subtotalSatang < $code->min_subtotal_satang) {
            $this->refuse('ใช้โค้ดนี้ได้เมื่อซื้อครบ ฿'.number_format($code->min_subtotal_satang / 100, $code->min_subtotal_satang % 100 ? 2 : 0));
        }

        return $code;
    }

    /** @return never */
    private function refuse(string $message): void
    {
        throw ValidationException::withMessages(['code' => $message]);
    }
}
