<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\MultiSport\ApiBasketballClient;
use App\Services\MultiSport\MultiSportFixtureImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

#[Signature('betly:enrich-basketball-halftime {--days=3 : Recent dates to refetch from API-Basketball} {--history : Refetch configured historical league seasons for half-time scores} {--sleep=6500 : Milliseconds between API-Basketball requests}')]
#[Description('Refetch API-Basketball games to store quarter/half-time scores for first-half models.')]
class EnrichBasketballHalftime extends Command
{
    public function handle(ApiBasketballClient $api, MultiSportFixtureImporter $importer): int
    {
        if (! $api->isConfigured()) {
            $this->warn('API-Basketball key is not configured.');

            return self::SUCCESS;
        }

        $days = max(1, min(7, (int) $this->option('days')));
        $sleepMs = max(0, min(15000, (int) $this->option('sleep')));
        $updated = 0;
        $created = 0;
        $skipped = 0;

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $date = Carbon::today()->subDays($offset);

            try {
                $result = $importer->importRows($api->gamesForDate($date));
                $updated += $result['updated'];
                $created += $result['created'];
                $skipped += $result['skipped'];
            } catch (Throwable $exception) {
                $skipped++;
                report($exception);
            }

            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        if ((bool) $this->option('history')) {
            $groups = Fixture::query()
                ->join('leagues', 'leagues.id', '=', 'fixtures.league_id')
                ->where('fixtures.sport', 'basketball')
                ->where('fixtures.status', FixtureStatus::Finished->value)
                ->where('fixtures.provider_id', 'like', 'api-basketball:%')
                ->selectRaw('leagues.provider_id as league_provider_id, fixtures.season, COUNT(*) as fixture_count')
                ->groupBy('leagues.provider_id', 'fixtures.season')
                ->havingRaw('COUNT(*) >= 20')
                ->orderByDesc('fixture_count')
                ->get();

            foreach ($groups as $group) {
                if (! preg_match('/^api-basketball:(\d+)$/', (string) $group->league_provider_id, $matches)) {
                    continue;
                }

                try {
                    $result = $importer->importRows($api->seasonGames((int) $matches[1], (int) $group->season));
                    $updated += $result['updated'];
                    $created += $result['created'];
                    $skipped += $result['skipped'];
                } catch (Throwable $exception) {
                    $skipped++;
                    report($exception);
                }

                if ($sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }
            }
        }

        $this->table(
            ['Created', 'Updated', 'Skipped'],
            [[$created, $updated, $skipped]],
        );

        return self::SUCCESS;
    }
}
