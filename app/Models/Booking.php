<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A visitor's appointment on a Builder site. Times are stored in UTC; the site's settings say which time zone to show. */
#[Fillable(['booking_service_id', 'booking_staff_id', 'service_name', 'staff_name', 'starts_at', 'ends_at', 'customer_name', 'phone', 'email', 'note', 'status', 'deposit_satang', 'deposit_status', 'deposit_session', 'deposit_due_at', 'deposit_paid_at', 'reminded_at', 'cancel_token_hash', 'ip_hash'])]
class Booking extends Model
{
    public const STATUSES = ['awaiting_deposit', 'pending', 'confirmed', 'attended', 'no_show', 'cancelled'];

    /** Statuses that still hold their time on the calendar. */
    public const HOLDING = ['pending', 'confirmed', 'attended', 'no_show'];

    protected $hidden = ['cancel_token_hash', 'ip_hash'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime', 'deposit_due_at' => 'immutable_datetime', 'deposit_paid_at' => 'immutable_datetime', 'deposit_satang' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(BookingService::class, 'booking_service_id');
    }

    /** Bookings that take up their time: kept ones, and ones whose deposit is still due within its hold. */
    public function scopeHolding(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereIn('status', self::HOLDING)
            ->orWhere(fn (Builder $held) => $held->where('status', 'awaiting_deposit')->where('deposit_due_at', '>', now())));
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'confirmed'], true) && $this->starts_at->isFuture();
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(BookingStaff::class, 'booking_staff_id');
    }
}
