<?php

namespace App\Console\Commands;

use App\Services\Bookmakers\SportyBetBooker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sportybet:warm-feeds {--days=3 : Number of days ahead to pre-fetch}')]
#[Description('Pre-fetch SportyBet match feeds so booking codes are created quickly.')]
class WarmSportyBetFeeds extends Command
{
    public function handle(SportyBetBooker $booker): int
    {
        $days = max(1, (int) $this->option('days'));
        $warm = 0;

        foreach (range(1, $days) as $day) {
            if ($booker->warm($day * 24) > 0) {
                $warm++;
            }
        }

        $this->info("SportyBet feeds warm for {$warm}/{$days} days.");

        return self::SUCCESS;
    }
}
