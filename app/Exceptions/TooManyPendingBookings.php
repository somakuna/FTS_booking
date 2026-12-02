<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * More than BookOnline::MAX_PENDING_PER_EMAIL unconfirmed online bookings
 * for one email address.
 */
class TooManyPendingBookings extends RuntimeException {}
