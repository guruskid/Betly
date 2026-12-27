<?php

namespace App\Jobs;

use App\Enums\FixtureStatus;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Services\Bookmakers\BettingSlipSettlementService;
use App\Services\Prediction\PredictionAnalyticsService;
use App\Services\Prediction\PredictionService;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SettlePredictionsJob implements ShouldQueue
{
    use Queueable;

    public function handle(
        PredictionSettlementService $settlement,
        PredictionService $predictions,
        PredictionAnalyticsService $analytics,
        BettingSlipSettlementService $slipSettlement,
    ): void {
        $predictions->lockStartedPredictions();
        $settled = 0;

        Fixture::query()
            ->where('status', FixtureStatus::Finished->value)
            ->whereHas('predictions', function ($predictionQuery): void {
                $predictionQuery->where(function ($inner): void {
                    $inner->whereDoesntHave('result')
                        ->orWhereHas('result', fn ($result) => $result->where('status', PredictionStatus::Pending->value));
                });
            })
            ->chunkById(100, function ($fixtures) use ($settlement, &$settled): void {
                foreach ($fixtures as $fixture) {
                    $settled += $settlement->settleFixture($fixture);
                }
            });

        Fixture::query()
            ->whereIn('status', [FixtureStatus::Postponed->value, FixtureStatus::Cancelled->value])
            ->whereHas('predictions', fn ($predictionQuery) => $predictionQuery->whereDoesntHave('result'))
            ->chunkById(100, function ($fixtures) use ($settlement, &$settled): void {
                foreach ($fixtures as $fixture) {
                    $settled += $settlement->voidFixturePredictions($fixture, $fixture->status->label());
                }
            });

        if ($settled > 0) {
            $analytics->clearCache();
        }

        $slipSettlement->settlePending();

        Log::info('Prediction settlement complete', ['settled' => $settled]);
    }
}
