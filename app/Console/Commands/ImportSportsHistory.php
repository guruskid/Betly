<?php

namespace App\Console\Commands;

use App\Services\MultiSport\ApiBasketballClient;
use App\Services\MultiSport\ApiRugbyClient;
use App\Services\MultiSport\EspnMultiSportClient;
use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\TheSportsDbMultiSportClient;
use App\Support\SportCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:import-sports-history {--sports= : Comma separated sport keys (default: all non-football sports)} {--espn-days=45 : Past days of ESPN results to import} {--rugby-season=2024 : API-Rugby season to import} {--cricket-days=30 : Past days of cricket results to import} {--sleep=120 : Milliseconds between provider requests}')]
#[Description('Backfill historical results for the non-football sports so their AI models can train.')]
class ImportSportsHistory extends Command
{
    public function handle(
        EspnMultiSportClient $espn,
        TheSportsDbMultiSportClient $sportsDb,
        ApiRugbyClient $apiRugby,
        ApiBasketballClient $apiBasketball,
        MultiSportFixtureImporter $importer,
    ): int {
        $sports = $this->sports();
        $espnDays = max(1, min(120, (int) $this->option('espn-days')));
        $cricketDays = max(1, min(120, (int) $this->option('cricket-days')));
        $rugbySeason = max(2000, min(2100, (int) $this->option('rugby-season')));
        $sleepMs = max(0, min(5000, (int) $this->option('sleep')));
        $today = Carbon::today();
        $rows = [];

        foreach ($sports as $sport) {
            $result = match (true) {
                $sport === 'basketball' => $this->mergeResults(
                    $this->importEspn($sport, $espn, $importer, $today, $espnDays, $sleepMs),
                    $this->importBasketballHistory($apiBasketball, $importer, $sleepMs),
                ),
                $espn->leagues($sport) !== [] => $this->importEspn($sport, $espn, $importer, $today, $espnDays, $sleepMs),
                $sport === 'rugby' => $this->importRugbyHistory($apiRugby, $importer, $rugbySeason),
                $sport === 'cricket' => $this->importTheSportsDb($sport, $sportsDb, $importer, $today, $cricketDays, $sleepMs),
                default => ['created' => 0, 'updated' => 0, 'skipped' => 0],
            };

            $rows[] = [SportCatalog::label($sport), $result['created'], $result['updated'], $result['skipped']];
        }

        $this->table(['Sport', 'Created', 'Updated', 'Skipped'], $rows);
        $this->info('Sport history import complete. Run `php artisan betly:train-ai --real-only --sport=all` to retrain.');

        return self::SUCCESS;
    }

    /**
     * @return array{created: int, updated: int, skipped: int}
     */
    private function importEspn(
        string $sport,
        EspnMultiSportClient $espn,
        MultiSportFixtureImporter $importer,
        Carbon $today,
        int $days,
        int $sleepMs,
    ): array {
        $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        for ($offset = $days; $offset >= 1; $offset--) {
            $date = $today->copy()->subDays($offset);

            foreach ($espn->leagues($sport) as $league) {
                $result = $importer->importRows($espn->eventsForDate($sport, $league, $date));
                $totals['created'] += $result['created'];
                $totals['updated'] += $result['updated'];
                $totals['skipped'] += $result['skipped'];

                if ($sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }
            }
        }

        return $totals;
    }

    /**
     * @return array{created: int, updated: int, skipped: int}
     */
    private function importBasketballHistory(
        ApiBasketballClient $apiBasketball,
        MultiSportFixtureImporter $importer,
        int $sleepMs,
    ): array {
        $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        if (! $apiBasketball->isConfigured()) {
            $this->warn('API-Basketball key is not configured; skipping global basketball history.');

            return $totals;
        }

        foreach ((array) config('betly.multi_sport.api_basketball.history_leagues', []) as $leagueId => $meta) {
            foreach ((array) ($meta['seasons'] ?? []) as $season) {
                $rows = $apiBasketball->seasonGames((int) $leagueId, is_numeric($season) ? (int) $season : (string) $season);
                $result = $importer->importRows($rows);
                $totals['created'] += $result['created'];
                $totals['updated'] += $result['updated'];
                $totals['skipped'] += $result['skipped'];

                // API-Basketball's free tier allows 10 requests a minute.
                usleep(max($sleepMs, 6500) * 1000);
            }
        }

        return $totals;
    }

    /**
     * @param  array{created: int, updated: int, skipped: int}  $left
     * @param  array{created: int, updated: int, skipped: int}  $right
     * @return array{created: int, updated: int, skipped: int}
     */
    private function mergeResults(array $left, array $right): array
    {
        return [
            'created' => $left['created'] + $right['created'],
            'updated' => $left['updated'] + $right['updated'],
            'skipped' => $left['skipped'] + $right['skipped'],
        ];
    }

    /**
     * @return array{created: int, updated: int, skipped: int}
     */
    private function importRugbyHistory(ApiRugbyClient $apiRugby, MultiSportFixtureImporter $importer, int $season): array
    {
        $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        if (! $apiRugby->isConfigured()) {
            $this->warn('API-Rugby key is not configured; skipping rugby history.');

            return $totals;
        }

        foreach ((array) config('betly.multi_sport.api_rugby.leagues', []) as $leagueId => $meta) {
            $rows = $apiRugby->seasonGames((int) $leagueId, $season, (array) $meta);
            $result = $importer->importRows($rows);
            $totals['created'] += $result['created'];
            $totals['updated'] += $result['updated'];
            $totals['skipped'] += $result['skipped'];
        }

        return $totals;
    }

    /**
     * @return array{created: int, updated: int, skipped: int}
     */
    private function importTheSportsDb(
        string $sport,
        TheSportsDbMultiSportClient $sportsDb,
        MultiSportFixtureImporter $importer,
        Carbon $today,
        int $days,
        int $sleepMs,
    ): array {
        $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        if (! $sportsDb->isConfigured()) {
            $this->warn('THESPORTSDB_API_KEY is not configured; skipping '.$sport.' history.');

            return $totals;
        }

        for ($offset = $days; $offset >= 1; $offset--) {
            $result = $importer->importRows($sportsDb->eventsForDate($sport, $today->copy()->subDays($offset)));
            $totals['created'] += $result['created'];
            $totals['updated'] += $result['updated'];
            $totals['skipped'] += $result['skipped'];

            usleep(max($sleepMs, 2200) * 1000);
        }

        foreach ((array) config('betly.multi_sport.thesportsdb.history_leagues', []) as $leagueId => $meta) {
            if (($meta['sport'] ?? null) !== $sport) {
                continue;
            }

            foreach ((array) ($meta['seasons'] ?? []) as $season) {
                $result = $importer->importRows(
                    $sportsDb->seasonEvents($sport, (int) $leagueId, (string) $season),
                );
                $totals['created'] += $result['created'];
                $totals['updated'] += $result['updated'];
                $totals['skipped'] += $result['skipped'];

                usleep(max($sleepMs, 2200) * 1000);
            }
        }

        return $totals;
    }

    /**
     * @return array<int, string>
     */
    private function sports(): array
    {
        $raw = trim((string) $this->option('sports'));

        if ($raw !== '') {
            return array_values(array_filter(array_map(
                fn (string $sport): string => strtolower(trim($sport)),
                explode(',', $raw),
            ), fn (string $sport): bool => $sport !== ''));
        }

        return array_values(array_diff(SportCatalog::keys(), ['football']));
    }
}
