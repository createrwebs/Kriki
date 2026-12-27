<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a site's visitors can book, such as a 60-minute cleaning. Capacity is how many people one time can take. */
#[Fillable(['name', 'description', 'duration_min', 'price_satang', 'deposit_satang', 'capacity', 'active', 'sort'])]
class BookingService extends Model
{
    protected function casts(): array
    {
        return ['duration_min' => 'integer', 'price_satang' => 'integer', 'deposit_satang' => 'integer', 'capacity' => 'integer', 'active' => 'boolean', 'sort' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function staff(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(BookingStaff::class, 'booking_service_staff', 'booking_service_id', 'booking_staff_id');
    }
}
