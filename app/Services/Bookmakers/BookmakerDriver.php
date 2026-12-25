<?php

namespace App\Services\Bookmakers;

use App\Models\BettingSlip;
use App\Models\BookmakerIntegration;

interface BookmakerDriver
{
    public function slug(): string;

    public function name(): string;

    public function supportsDirectBooking(BookmakerIntegration $integration): bool;

    /**
     * Whether this driver can book every selection on the slip directly.
     * When false, the slip still exists as a copy-ready manual transfer list.
     */
    public function supportsSlip(BettingSlip $slip): bool;

    public function createBooking(BettingSlip $slip, BookmakerIntegration $integration): BookingResult;

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(BettingSlip $slip, BookmakerIntegration $integration): array;

    public function manualInstructions(BookmakerIntegration $integration): string;
}
