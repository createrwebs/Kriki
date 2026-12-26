<?php

namespace App\Lab\Shop;

use RuntimeException;

/** The order is not in a status that allows this change. */
final class OrderStateError extends RuntimeException {}
