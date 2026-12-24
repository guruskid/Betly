<?php

namespace App\Console\Commands;

use App\Services\MultiSport\ApiBasketballClient;
use App\Services\MultiSport\EspnMultiSportClient;
use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\SportyBetBasketballClient;
use App\Services\MultiSport\SportyBetTableTennisClient;
use App\Services\MultiSport\SportyBetTennisClient;
use App\Services\MultiSport\TheSportsDbMultiSportClient;
use App\Support\SportCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:sync-sports {--sports= : Comma separated sport keys (default: all enabled non-football sports)} {--days-back=1 : Days before today to sync} {--days-forward=7 : Days after today to sync} {--sleep=120 : Milliseconds between provider requests} {--predict : Generate predictions after syncing} {--limit=120 : Prediction limit when --predict is used}')]
#[Description('Import fixtures, live scores and results for basketball, tennis, table tennis, rugby, ice hockey and cricket.')]
class SyncSports extends Command
{
    public function handle(
        EspnMultiSportClient $espn,
        TheSportsDbMultiSportClient $sportsDb,
        ApiBasketballClient $apiBasketball,
        SportyBetBasketballClient $sportyBetBasketball,
        SportyBetTennisClient $sportyBetTennis,
        SportyBetTableTennisClient $sportyBetTableTennis,
        MultiSportFixtureImporter $importer,
    ): int {
        $sports = $this->sports();
        $daysBack = max(0, min(60, (int) $this->option('days-back')));
        $daysForward = max(0, min(60, (int) $this->option('days-forward')));
        $sleepMs = max(0, min(5000, (int) $this->option('sleep')));
        $today = Carbon::today();

        $rows = [];
        $totalCreated = 0;
        $totalUpdated = 0;
        $totalSkipped = 0;

        foreach ($sports as $sport) {
            $created = $updated = $skipped = 0;
            $espnLeagues = $espn->leagues($sport);
            $usesSportsDb = $sportsDb->sportName($sport) !== null && $sportsDb->isConfigured();

            for ($offset = -$daysBack; $offset <= $daysForward; $offset++) {
                $date = $today->copy()->addDays($offset);

                if ($espnLeagues !== []) {
                    foreach ($espnLeagues as $league) {
                        $fetched = $espn->eventsForDate($sport, $league, $date);
                        $result = $importer->importRows($fetched);
                        $created += $result['created'];
                        $updated += $result['updated'];
                        $skipped += $result['skipped'];

                        if ($sleepMs > 0) {
                            usleep($sleepMs * 1000);
                        }
                    }
                }

                if ($sport === 'basketball' && $apiBasketball->isConfigured() && $offset >= -1 && $offset <= 1) {
                    $fetched = $apiBasketball->gamesForDate($date);
                    $result = $importer->importRows($fetched);
                    $created += $result['created'];
                    $updated += $result['updated'];
                    $skipped += $result['skipped'];

                    // API-Basketball's free tier allows 10 requests a minute.
                    usleep(max($sleepMs, 6500) * 1000);
                }

                if ($usesSportsDb) {
                    $fetched = $sportsDb->eventsForDate($sport, $date);
                    $result = $importer->importRows($fetched);
                    $created += $result['created'];
                    $updated += $result['updated'];
                    $skipped += $result['skipped'];

                    // TheSportsDB's public key allows roughly 30 calls a minute.
                    usleep(max($sleepMs, 2200) * 1000);
                }
            }

            if ($sport === 'basketball') {
                $result = $importer->importRows($sportyBetBasketball->upcomingEvents());
                $created += $result['created'];
                $updated += $result['updated'];
                $skipped += $result['skipped'];
            }

            if ($sport === 'tennis') {
                $result = $importer->importRows($sportyBetTennis->upcomingEvents());
                $created += $result['created'];
                $updated += $result['updated'];
                $skipped += $result['skipped'];
            }

            if ($sport === 'table_tennis') {
                $result = $importer->importRows($sportyBetTableTennis->upcomingEvents());
                $created += $result['created'];
                $updated += $result['updated'];
                $skipped += $result['skipped'];
            }

            $rows[] = [SportCatalog::label($sport), $created, $updated, $skipped];
            $totalCreated += $created;
            $totalUpdated += $updated;
            $totalSkipped += $skipped;
        }

        $this->table(['Sport', 'Created', 'Updated', 'Skipped'], $rows);
        $this->info("Multi-sport sync complete: {$totalCreated} created, {$totalUpdated} updated, {$totalSkipped} skipped.");

        if ($this->option('predict')) {
            return $this->call('betly:generate-predictions', [
                '--limit' => (int) $this->option('limit'),
            ]);
        }

        return self::SUCCESS;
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
