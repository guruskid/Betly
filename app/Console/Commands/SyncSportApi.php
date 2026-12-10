<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Services\Football\SportApiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:sync-sportapi {--lineups : Sync confirmed lineups} {--stats : Sync detailed match statistics} {--backfill-lineups : Backfill lineups for recently finished matches} {--days=1 : Days ahead to look for lineups} {--finished-days=2 : Days back to look for finished matches} {--history-days=14 : Days back to backfill finished lineups} {--window=120 : Only fetch lineups within this many minutes of kick-off} {--limit=30 : Maximum fixtures per run}')]
#[Description('Enrich fixtures with SportAPI confirmed lineups and match statistics.')]
class SyncSportApi extends Command
{
    public function handle(SportApiService $sportApi): int
    {
        if (! $sportApi->isConfigured()) {
            $this->warn('SPORTAPI_KEY is not configured; skipping SportAPI enrichment.');

            return self::SUCCESS;
        }

        $lineups = (bool) $this->option('lineups');
        $statistics = (bool) $this->option('stats');
        $backfill = (bool) $this->option('backfill-lineups');

        if (! $lineups && ! $statistics && ! $backfill) {
            $lineups = true;
        }

        $limit = max(1, min(200, (int) $this->option('limit')));

        if ($lineups) {
            $result = $sportApi->syncLineups(
                max(1, min(14, (int) $this->option('days'))),
                $limit,
                max(30, min(240, (int) $this->option('window'))),
            );

            $this->table(
                ['Checked', 'Mapped', 'Lineups saved', 'Not available', 'Not mapped'],
                [[$result['checked'], $result['mapped'], $result['lineups'], $result['unavailable'], $result['missing']]],
            );
        }

        if ($backfill) {
            $result = $sportApi->syncHistoricalLineups(
                max(1, min(90, (int) $this->option('history-days'))),
                $limit,
            );

            $this->table(
                ['Checked', 'Mapped', 'Lineups saved', 'Not available', 'Not mapped'],
                [[$result['checked'], $result['mapped'], $result['lineups'], $result['unavailable'], $result['missing']]],
            );
        }

        if ($statistics) {
            $result = $sportApi->syncStatistics(
                max(1, min(30, (int) $this->option('finished-days'))),
                $limit,
            );

            $this->table(
                ['Checked', 'Mapped', 'Stats saved', 'Not available', 'Not mapped'],
                [[$result['checked'], $result['mapped'], $result['updated'], $result['unavailable'], $result['missing']]],
            );
        }

        SystemSetting::put('football.sportapi_last_sync_at', now()->toIso8601String(), 'datetime', 'football');

        return self::SUCCESS;
    }
}
