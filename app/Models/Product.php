<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Something a Builder site sells. Stock null means no limit; options are choices such as sizes, which share the stock. */
#[Fillable(['name', 'description', 'category', 'price_satang', 'stock', 'options', 'image_path', 'active', 'sort'])]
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

    /** Most combinations one product may offer, such as 10 sizes × 10 colours. */
    public const MAX_CHOICES = 100;

    /**
     * Every choice a buyer can pick: one value of each kind, joined with " / " in the owner's order,
     * such as ["S / ขาว", "S / ดำ", "M / ขาว", "M / ดำ"]. A product with one kind gives plain values ["S", "M"].
     * Empty when the product has no options.
     */
    public function choices(): array
    {
        $combos = [];
        foreach ($this->options ?? [] as $option) {
            $values = array_map(fn ($v) => (string) $v, $option['values'] ?? []);
            if ($values === []) continue;
            $combos = $combos === [] ? $values : array_merge(...array_map(fn ($left) => array_map(fn ($v) => $left.' / '.$v, $values), $combos));
        }

        return $combos;
    }

    /** "ไซซ์ และ สี", for asking a buyer to pick. */
    public function optionNames(): string
    {
        return collect($this->options ?? [])->pluck('name')->implode(' และ ');
    }
}
