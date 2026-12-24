<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\Prediction\PredictionService;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:backfill-sport-markets {--sport=basketball : Sport key} {--days=2 : Look back this many finished days} {--since= : Explicit start date YYYY-MM-DD} {--limit=200 : Maximum fixtures per run}')]
#[Description('Generate newly supported markets for recently finished fixtures without overwriting existing markets, then settle them.')]
class BackfillSportMarkets extends Command
{
    public function handle(PredictionService $predictions, PredictionSettlementService $settlement): int
    {
        @set_time_limit(0);

        $sport = strtolower(trim((string) $this->option('sport'))) ?: 'basketball';
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $since = $this->option('since')
            ? Carbon::parse((string) $this->option('since'))->startOfDay()
            : now()->subDays(max(1, min(60, (int) $this->option('days'))));
        $requiredMarkets = match ($sport) {
            'basketball' => ['match_result', 'point_spread', 'total_points', 'team_points', 'total_free_throws', 'ht_total_points'],
            'table_tennis' => ['match_result', 'point_spread', 'total_points', 'first_game_total_points'],
            default => ['match_result'],
        };

        $fixtures = Fixture::query()
            ->where('sport', $sport)
            ->where('status', FixtureStatus::Finished->value)
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '>=', $since)
            ->where(function ($query) use ($requiredMarkets): void {
                foreach ($requiredMarkets as $code) {
                    $query->orWhereDoesntHave('predictions', fn ($prediction) => $prediction
                        ->whereHas('market', fn ($market) => $market->where('code', $code)));
                }
            })
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderBy('kickoff_at')
            ->limit($limit)
            ->get();

        if ($fixtures->isEmpty()) {
            $this->info('No finished fixtures need market backfilling.');

            return self::SUCCESS;
        }

        $this->info("Backfilling missing markets for {$fixtures->count()} finished {$sport} fixture(s)...");
        $result = $predictions->generateMissingMarketsForHistoricalFixtures($fixtures);

        $settled = 0;

        foreach ($fixtures as $fixture) {
            try {
                $settled += $settlement->settleFixture($fixture->fresh(['league', 'homeTeam', 'awayTeam']), false);
            } catch (\Throwable $exception) {
                $result['errors'][$fixture->id] = $exception->getMessage();
            }
        }

        $this->table(
            ['Fixtures', 'New prediction rows', 'Settled', 'Errors'],
            [[$result['fixtures'], $result['predictions'], $settled, count($result['errors'])]],
        );

        foreach ($result['errors'] as $fixtureId => $error) {
            $this->warn("Fixture {$fixtureId}: {$error}");
        }

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
