<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A visitor's answer to a form on a Builder site, kept in the platform database. */
#[Fillable(['section_id', 'form_title', 'data', 'status', 'ip_hash'])]
class SiteFormEntry extends Model
{
    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }
}
