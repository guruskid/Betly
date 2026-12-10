<?php

namespace App\Console\Commands;

use App\Services\Bookmakers\SportyBetBooker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('sportybet:warm-feeds {--days=3 : Number of days ahead to pre-fetch}')]
#[Description('Pre-fetch SportyBet match feeds so booking codes are created quickly.')]
class WarmSportyBetFeeds extends Command
{
    public function handle(SportyBetBooker $booker): int
    {
        $days = max(1, (int) $this->option('days'));
        $warm = 0;

        try {
            foreach (range(1, $days) as $day) {
                if ($booker->warm($day * 24) > 0) {
                    $warm++;
                }
            }
        } catch (Throwable $exception) {
            Log::warning('SportyBet feed warm failed; the next scheduler run will retry', [
                'error' => $exception->getMessage(),
            ]);
            $this->warn('SportyBet feed warming is temporarily unavailable. The next scheduled run will retry.');

            return self::SUCCESS;
        }

        $this->info("SportyBet feeds warm for {$warm}/{$days} days.");

        return self::SUCCESS;
    }
}
