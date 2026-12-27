<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dentist, stylist or therapist that visitors can book. They keep their own calendar;
 * with no services listed they offer every service, and with no hours of their own they
 * work the site's hours.
 */
#[Fillable(['name', 'active', 'sort'])]
class BookingStaff extends Model
{
    protected $table = 'booking_staff';

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(BookingService::class, 'booking_service_staff', 'booking_staff_id', 'booking_service_id');
    }

    public function hours(): HasMany
    {
        return $this->hasMany(BookingHour::class, 'booking_staff_id');
    }

    public function offers(BookingService $service): bool
    {
        $ids = $this->relationLoaded('services') ? $this->services->modelKeys() : $this->services()->pluck('booking_services.id')->all();

        return $ids === [] || in_array($service->getKey(), $ids, true);
    }
}
