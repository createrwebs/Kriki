<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How one Builder site takes bookings: its time zone, how far ahead and how close to now people may book. */
#[Fillable(['timezone', 'slot_interval_min', 'min_notice_min', 'max_days_ahead', 'shared_schedule', 'auto_confirm', 'send_reminders'])]
class BookingSetting extends Model
{
    public const DEFAULTS = [
        'timezone' => 'Asia/Bangkok', 'slot_interval_min' => 30, 'min_notice_min' => 60,
        'max_days_ahead' => 60, 'shared_schedule' => true, 'auto_confirm' => true, 'send_reminders' => true,
    ];

    protected $attributes = self::DEFAULTS;

    protected function casts(): array
    {
        return [
            'slot_interval_min' => 'integer', 'min_notice_min' => 'integer', 'max_days_ahead' => 'integer',
            'shared_schedule' => 'boolean', 'auto_confirm' => 'boolean', 'send_reminders' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }
}
