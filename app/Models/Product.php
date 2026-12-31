<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Something a Builder site sells. Stock null means no limit; options are choices such as sizes.
 * The choices share the stock, unless choice_stock counts each one ({"M / ดำ": 4}); then stock is their total.
 */
#[Fillable(['name', 'description', 'category', 'price_satang', 'stock', 'choice_stock', 'options', 'image_path', 'active', 'sort'])]
class Product extends Model
{
    protected function casts(): array
    {
        return ['price_satang' => 'integer', 'stock' => 'integer', 'choice_stock' => 'array', 'options' => 'array', 'active' => 'boolean', 'sort' => 'integer'];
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

    /** Whether each choice has its own count. */
    public function tracksChoices(): bool
    {
        return is_array($this->choice_stock) && $this->choices() !== [];
    }

    /**
     * How many are left of one choice, or of the product when choices share the stock; null for no limit.
     * A choice the owner has not counted has none left.
     */
    public function leftFor(?string $choice): ?int
    {
        if (! $this->tracksChoices()) {
            return $this->stock;
        }

        return $choice === null ? 0 : max(0, (int) ($this->choice_stock[$choice] ?? 0));
    }

    /** @return array<string, int> every current choice with how many are left of it, for a product that counts each choice */
    public function choiceStockView(): array
    {
        if (! $this->tracksChoices()) {
            return [];
        }
        $left = [];
        foreach ($this->choices() as $choice) {
            $left[$choice] = $this->leftFor($choice);
        }

        return $left;
    }

    /** Sets the count of each choice and keeps the product's total in step. */
    public function setChoiceStock(array $counts): void
    {
        $clean = [];
        foreach ($counts as $choice => $count) {
            $clean[(string) $choice] = max(0, (int) $count);
        }
        $this->choice_stock = $clean;
        $this->stock = array_sum($clean);
    }
}
