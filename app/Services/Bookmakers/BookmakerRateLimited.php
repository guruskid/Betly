<?php

namespace App\Services\Bookmakers;

use RuntimeException;

/**
 * The bookmaker is throttling requests. Retrying immediately makes it worse,
 * so the caller should ask the user to try again shortly instead of treating
 * the slip as unsupported.
 */
class BookmakerRateLimited extends RuntimeException {}
