<?php

namespace App\Lab\Shop;

use RuntimeException;

/** The shop owner has paused new orders. */
final class ShopClosed extends RuntimeException {}
