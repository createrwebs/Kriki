<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One line of an order, with the name and price the product had when the order was placed. */
#[Fillable(['product_id', 'name', 'choice', 'unit_price_satang', 'qty'])]
class OrderItem extends Model
{
    protected function casts(): array
    {
        return ['unit_price_satang' => 'integer', 'qty' => 'integer'];
    }
}
