<?php

namespace App\Lab\Booking;

use RuntimeException;

/** The time asked for is not one the service offers that day. */
final class NotAnOfferedTime extends RuntimeException {}
