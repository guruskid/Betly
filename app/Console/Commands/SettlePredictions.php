<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\Bookmakers\BettingSlipSettlementService;
use App\Services\Prediction\PredictionAnalyticsService;
use App\Services\Prediction\PredictionService;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:settle-predictions {--fixture= : Settle a single fixture id}')]
#[Description('Lock started predictions and settle finished or voided fixtures immutably.')]
class SettlePredictions extends Command
{
    public function handle(
        PredictionSettlementService $settlement,
        PredictionService $predictions,
        PredictionAnalyticsService $analytics,
        BettingSlipSettlementService $slipSettlement,
    ): int {
        $locked = $predictions->lockStartedPredictions();
        $this->info("Locked {$locked} predictions that have kicked off.");

        $query = Fixture::query()
            ->whereIn('status', [FixtureStatus::Finished->value, FixtureStatus::Postponed->value, FixtureStatus::Cancelled->value])
            ->whereHas('predictions')
            ->with(['homeTeam', 'awayTeam', 'league']);

        if ($fixtureId = $this->option('fixture')) {
            $query->whereKey((int) $fixtureId);
        }

        $settled = 0;
        $processed = 0;
        $query->chunkById(100, function ($fixtures) use ($settlement, &$settled, &$processed): void {
            foreach ($fixtures as $fixture) {
                $processed++;
                $settled += $fixture->status === FixtureStatus::Finished
                    ? $settlement->settleFixture($fixture)
                    : $settlement->voidFixturePredictions($fixture, $fixture->status->label());
            }
        });

        if ($settled > 0) {
            $analytics->clearCache();
        }

        $slips = $slipSettlement->settlePending();

        $this->table(['Fixtures processed', 'Prediction outcomes', 'Slips settled'], [[$processed, $settled, $slips]]);
        $this->info('Settlement complete. Existing historical outcomes were not modified.');

        return self::SUCCESS;
    }
}
