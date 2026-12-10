<?php

namespace App\Console\Commands;

use App\Services\Bookmakers\BetKingBooker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('betking:warm-feeds {--days=4 : Number of days ahead to pre-fetch}')]
#[Description('Pre-fetch BetKing match feeds so booking codes are created quickly.')]
class WarmBetKingFeeds extends Command
{
    public function handle(BetKingBooker $booker): int
    {
        $days = max(1, (int) $this->option('days'));

        $dates = collect(range(0, $days - 1))
            ->map(fn (int $offset): string => Carbon::now('Africa/Lagos')->addDays($offset)->toDateString())
            ->all();

        try {
            $count = $booker->warm($dates);
        } catch (Throwable $exception) {
            Log::warning('BetKing feed warm failed; the next scheduler run will retry', [
                'error' => $exception->getMessage(),
            ]);
            $this->warn('BetKing feed warming is temporarily unavailable. The next scheduled run will retry.');

            return self::SUCCESS;
        }

        $this->info("BetKing feeds warm for {$count}/".count($dates).' days.');

        return self::SUCCESS;
    }
}
