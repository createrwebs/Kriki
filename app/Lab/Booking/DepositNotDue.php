<?php

namespace App\Lab\Booking;

/** The booking has no deposit waiting to be paid, or its hold has run out. */
final class DepositNotDue extends \RuntimeException {}
