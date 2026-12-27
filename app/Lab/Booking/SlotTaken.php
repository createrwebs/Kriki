<?php

namespace App\Lab\Booking;

use RuntimeException;

/** The time has no place left, or the booking can no longer change. */
final class SlotTaken extends RuntimeException {}
