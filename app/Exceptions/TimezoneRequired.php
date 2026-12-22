<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A monthly test goes out at a local time, so the account needs a timezone before one can be turned on.
 */
class TimezoneRequired extends RuntimeException {}
