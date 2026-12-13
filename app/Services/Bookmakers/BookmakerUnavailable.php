<?php

namespace App\Services\Bookmakers;

use RuntimeException;

/**
 * The bookmaker was unreachable, blocked the request, or returned a response
 * that could not be understood. This is a temporary provider problem, not a
 * missing market, so it must not be reported as "the bookmaker does not list
 * this match".
 */
class BookmakerUnavailable extends RuntimeException {}
