<?php

namespace App\Services\Bookmakers;

use App\Models\BookmakerIntegration;
use App\Services\Bookmakers\Drivers\Bet9jaDriver;
use App\Services\Bookmakers\Drivers\BetKingDriver;
use App\Services\Bookmakers\Drivers\SportyBetDriver;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class BookmakerManager
{
    /**
     * @return array<string, BookmakerDriver>
     */
    public function drivers(): array
    {
        return [
            'sportybet' => new SportyBetDriver,
            'bet9ja' => new Bet9jaDriver,
            'betking' => new BetKingDriver,
        ];
    }

    public function driver(BookmakerIntegration|string $bookmaker): BookmakerDriver
    {
        $slug = $bookmaker instanceof BookmakerIntegration ? $bookmaker->driver : $bookmaker;

        return $this->drivers()[$slug]
            ?? throw new InvalidArgumentException("No bookmaker driver registered for [{$slug}].");
    }

    /**
     * @return Collection<int, BookmakerIntegration>
     */
    public function enabled(): Collection
    {
        return BookmakerIntegration::query()->where('is_enabled', true)->orderBy('name')->get();
    }
}
