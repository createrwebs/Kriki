<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One opening period on one weekday (ISO: 1 = Monday ... 7 = Sunday), in the site's own time zone. A day can have several. */
#[Fillable(['lab_project_id', 'weekday', 'opens_at', 'closes_at'])]
class BookingHour extends Model
{
    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /** "09:00", whether the database gave "09:00:00" or "09:00". */
    public function opensAt(): string
    {
        return substr((string) $this->opens_at, 0, 5);
    }

    public function closesAt(): string
    {
        return substr((string) $this->closes_at, 0, 5);
    }
}
