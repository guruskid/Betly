<?php

namespace Database\Seeders;

use App\Models\BookmakerIntegration;
use Illuminate\Database\Seeder;

class BookmakerSeeder extends Seeder
{
    public function run(): void
    {
        BookmakerIntegration::firstOrCreate(
            ['slug' => 'sportybet'],
            [
                'name' => 'SportyBet',
                'driver' => 'sportybet',
                'logo_url' => '/images/bookmakers/sportybet.jpg',
                'website_url' => 'https://www.sportybet.com',
                'betting_url' => 'https://www.sportybet.com/ng/sport/football',
                'is_enabled' => true,
                'supports_direct_booking' => false,
                'configuration' => [
                    'manual_instructions' => 'Betly can create a real SportyBet code for 1X2, Double Chance, Draw No Bet, Both Teams To Score and the 0.5 to 3.5 goal lines. '
                        .'For any other market, add the selection in SportyBet and use its Share slip option.',
                ],
            ],
        );

        BookmakerIntegration::firstOrCreate(
            ['slug' => 'bet9ja'],
            [
                'name' => 'Bet9ja',
                'driver' => 'bet9ja',
                'logo_url' => '/images/bookmakers/bet9ja.jpg',
                'website_url' => 'https://www.bet9ja.com',
                'betting_url' => 'https://www.bet9ja.com/Sport/Football',
                'is_enabled' => true,
                'supports_direct_booking' => true,
                'configuration' => [
                    'manual_instructions' => 'Betly creates a real Bet9ja booking code when Bet9ja lists every selection. If a match is missing, copy the remaining selections into Bet9ja manually.',
                ],
            ],
        );

        BookmakerIntegration::firstOrCreate(
            ['slug' => 'betking'],
            [
                'name' => 'BetKing',
                'driver' => 'betking',
                'logo_url' => '/images/bookmakers/betking.svg',
                'website_url' => 'https://www.betking.com',
                'betting_url' => 'https://www.betking.com/sports/football',
                'is_enabled' => true,
                'supports_direct_booking' => false,
                'configuration' => [
                    'manual_instructions' => 'Betly can create a real BetKing code for 1X2, Double Chance, Draw No Bet, Both Teams To Score and the 0.5 to 3.5 goal lines. '
                        .'For any other market, add the selection in the BetKing app and use its share/save option.',
                ],
            ],
        );
    }
}
