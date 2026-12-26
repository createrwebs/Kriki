<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payment a buyer made against an order, such as a PromptPay transfer slip the shop owner checks. */
#[Fillable(['method', 'amount_satang', 'status', 'provider_ref', 'slip_path', 'reviewed_at', 'reviewed_by', 'raw'])]
class OrderPayment extends Model
{
    public const STATUSES = ['pending_review', 'accepted', 'rejected'];

    protected $hidden = ['slip_path', 'raw'];

    protected function casts(): array
    {
        return ['amount_satang' => 'integer', 'reviewed_at' => 'immutable_datetime', 'raw' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
