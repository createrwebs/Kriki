<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A day the site takes no bookings, such as a public holiday. */
#[Fillable(['date', 'note'])]
class BookingClosure extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
