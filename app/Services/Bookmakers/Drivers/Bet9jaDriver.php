<?php

namespace App\Services\Bookmakers\Drivers;

use App\Models\BookmakerIntegration;
use App\Services\Bookmakers\ConfigurableBookmakerDriver;

class Bet9jaDriver extends ConfigurableBookmakerDriver
{
    public function slug(): string
    {
        return 'bet9ja';
    }

    public function name(): string
    {
        return 'Bet9ja';
    }

    protected function marketCodeMap(): array
    {
        return [
            'Match Result' => ['Home Win' => '1', 'Draw' => 'X', 'Away Win' => '2'],
            'Double Chance' => ['Home or Draw' => '1X', 'Home or Away' => '12', 'Draw or Away' => 'X2'],
            'Draw No Bet' => ['Home (Draw No Bet)' => '1', 'Away (Draw No Bet)' => '2'],
            'Total Goals 0.5' => ['Over 0.5 Goals' => 'Over 0.5'],
            'Total Goals 1.5' => ['Over 1.5 Goals' => 'Over 1.5', 'Under 1.5 Goals' => 'Under 1.5'],
            'Total Goals 2.5' => ['Over 2.5 Goals' => 'Over 2.5', 'Under 2.5 Goals' => 'Under 2.5'],
            'Total Goals 3.5' => ['Over 3.5 Goals' => 'Over 3.5', 'Under 3.5 Goals' => 'Under 3.5'],
            'Both Teams To Score' => ['Both Teams To Score — Yes' => 'GG', 'Both Teams To Score — No' => 'NG'],
            'Half-time Result' => ['Home Win at Half-time' => '1', 'Draw at Half-time' => 'X', 'Away Win at Half-time' => '2'],
            'Half-time Goals 1.5' => ['Over 1.5 First-Half Goals' => 'Over 1.5', 'Under 1.5 First-Half Goals' => 'Under 1.5'],
            'Half-time / Full-time' => [
                'Home / Home' => '1/1', 'Home / Draw' => '1/X', 'Home / Away' => '1/2',
                'Draw / Home' => 'X/1', 'Draw / Draw' => 'X/X', 'Draw / Away' => 'X/2',
                'Away / Home' => '2/1', 'Away / Draw' => '2/X', 'Away / Away' => '2/2',
            ],
        ];
    }

    protected function defaultInstructions(BookmakerIntegration $integration): string
    {
        return 'Bet9ja booking codes can only be created inside Bet9ja or via authorised partner access. '
            .'Copy each selection into Bet9ja and use the Share/Save slip option to receive a real code. '
            .'Betly never displays a code that the bookmaker has not confirmed.';
    }
}
