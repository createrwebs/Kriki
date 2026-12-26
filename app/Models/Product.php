<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Something a Builder site sells. Stock null means no limit; options are choices such as sizes, which share the stock. */
#[Fillable(['name', 'description', 'price_satang', 'stock', 'options', 'image_path', 'active', 'sort'])]
class Product extends Model
{
    protected function casts(): array
    {
        return ['price_satang' => 'integer', 'stock' => 'integer', 'options' => 'array', 'active' => 'boolean', 'sort' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(LabProject::class, 'lab_project_id');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** Every choice a buyer can pick, such as ["S", "M", "L"]; empty when the product has no options. */
    public function choices(): array
    {
        return collect($this->options ?? [])->flatMap(fn (array $option) => $option['values'] ?? [])->map(fn ($v) => (string) $v)->values()->all();
    }
}
