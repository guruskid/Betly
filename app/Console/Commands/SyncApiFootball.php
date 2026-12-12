<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Services\Football\ApiFootballSupplementImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:sync-api-football {--days-back= : Days before today to import} {--days-forward= : Days after today to import} {--leagues= : Comma separated API-Football league ids} {--live-only : Only refresh live scores} {--no-live : Skip the live score refresh} {--predict : Generate predictions after importing} {--limit=120 : Prediction limit when --predict is used}')]
#[Description('Fill fixtures and live scores from API-Football for the competitions the primary feed does not cover.')]
class SyncApiFootball extends Command
{
    public function handle(ApiFootballSupplementImporter $importer): int
    {
        if (! $importer->isConfigured()) {
            $this->warn('API_FOOTBALL_KEY is not configured; skipping the API-Football supplement.');

            return self::SUCCESS;
        }

        $leagueIds = $this->leagueIds($importer);
        $liveOnly = (bool) $this->option('live-only');
        $rows = [];

        if (! $liveOnly) {
            $daysBack = max(0, (int) ($this->option('days-back') ?: config('football.api_football_days_back', 1)));
            $daysForward = max(0, (int) ($this->option('days-forward') ?: config('football.api_football_days_forward', 14)));

            $result = $importer->importDateRange(
                Carbon::today()->subDays($daysBack),
                Carbon::today()->addDays($daysForward),
                $leagueIds,
            );

            $rows[] = [
                'Fixtures',
                $result['leagues'],
                $result['created'],
                $result['updated'],
                $result['finished'],
                $result['skipped'],
            ];
        }

        if ($liveOnly || ! $this->option('no-live')) {
            $live = $importer->importLive($leagueIds);

            $rows[] = [
                'Live',
                $live['leagues'],
                $live['created'],
                $live['updated'],
                $live['finished'],
                $live['skipped'],
            ];
        }

        $this->table(['Scope', 'Leagues', 'Created', 'Updated', 'Finished', 'Skipped'], $rows);
        SystemSetting::put('football.api_football_last_sync_at', now()->toIso8601String(), 'datetime', 'football');

        if ($this->option('predict')) {
            return $this->call('betly:generate-predictions', [
                '--limit' => (int) $this->option('limit'),
            ]);
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, int>
     */
    private function leagueIds(ApiFootballSupplementImporter $importer): array
    {
        $raw = trim((string) $this->option('leagues'));

        if ($raw === '') {
            return $importer->configuredLeagueIds();
        }

        return array_values(array_filter(
            array_map(fn (string $id): int => (int) trim($id), explode(',', $raw)),
            fn (int $id): bool => $id > 0,
        ));
    }
}
