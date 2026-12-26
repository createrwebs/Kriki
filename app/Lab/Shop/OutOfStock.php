<?php

namespace App\Lab\Shop;

use RuntimeException;

/** A product does not have enough stock left for the order. */
final class OutOfStock extends RuntimeException
{
    public function __construct(public readonly string $productName, public readonly int $left)
    {
        parent::__construct($left > 0 ? "$productName เหลือ $left ชิ้น กรุณาลดจำนวนแล้วสั่งใหม่" : "$productName หมดแล้ว");
    }
}
