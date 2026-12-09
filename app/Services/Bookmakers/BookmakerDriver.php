<?php

namespace App\Services\Bookmakers;

use App\Models\BettingSlip;
use App\Models\BookmakerIntegration;

interface BookmakerDriver
{
    public function slug(): string;

    public function name(): string;

    public function supportsDirectBooking(BookmakerIntegration $integration): bool;

    public function createBooking(BettingSlip $slip, BookmakerIntegration $integration): BookingResult;

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(BettingSlip $slip, BookmakerIntegration $integration): array;

    public function manualInstructions(BookmakerIntegration $integration): string;
}
