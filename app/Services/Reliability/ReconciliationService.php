<?php

namespace App\Services\Reliability;

use App\Enums\FixtureStatus;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Services\Prediction\PredictionService;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ReconciliationService
{
    public function __construct(
        private readonly PredictionSettlementService $settlement,
        private readonly PredictionService $predictions,
        private readonly int $notificationRetentionDays = 90,
    ) {}

    /**
     * @return array<string, array<string, int>>
     */
    public function reconcile(bool $apply = false): array
    {
        $finishedPending = $this->finishedWithPendingQuery()->get();
        $upcomingMissing = Fixture::upcoming()
            ->whereDoesntHave('predictions')
            ->orderBy('kickoff_at')
            ->limit(100)
            ->get();
        $historyMismatches = $this->historyMismatchCandidates()
            ->filter(function (Prediction $prediction): bool {
                $historyStatus = $prediction->history?->status?->value;
                $resultStatus = $prediction->result?->status?->value;

                return $prediction->history === null
                    || ($resultStatus !== null && $historyStatus !== $resultStatus)
                    || ($resultStatus === null && $prediction->history?->status?->isSettled());
            });
        $expiredSubscriptions = Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->get();
        $retentionDays = max(1, (int) SystemSetting::get(
            'notifications.retention_days',
            $this->notificationRetentionDays,
        ));
        $oldNotifications = DB::table('notifications')
            ->where('created_at', '<=', now()->subDays($retentionDays));

        $result = [
            'finished_pending' => ['found' => $finishedPending->count(), 'corrected' => 0],
            'upcoming_without_predictions' => ['found' => $upcomingMissing->count(), 'corrected' => 0, 'errors' => 0],
            'history_mismatch' => ['found' => $historyMismatches->count(), 'corrected' => 0],
            'expired_subscriptions' => ['found' => $expiredSubscriptions->count(), 'corrected' => 0],
            'stale_notifications' => ['found' => (int) (clone $oldNotifications)->count(), 'corrected' => 0],
        ];

        if (! $apply) {
            return $result;
        }

        foreach ($finishedPending as $fixture) {
            $result['finished_pending']['corrected'] += $this->settlement->settleFixture($fixture);
        }

        if ($upcomingMissing->isNotEmpty()) {
            $generation = $this->predictions->generateForFixtures($upcomingMissing);
            $result['upcoming_without_predictions']['corrected'] = $generation['predictions'];
            $result['upcoming_without_predictions']['errors'] = count($generation['errors']);
        }

        foreach ($historyMismatches as $prediction) {
            if ($this->repairHistory($prediction)) {
                $result['history_mismatch']['corrected']++;
            }
        }

        $result['expired_subscriptions']['corrected'] = Subscription::query()
            ->whereKey($expiredSubscriptions->modelKeys())
            ->where('status', 'active')
            ->update(['status' => 'expired']);

        $result['stale_notifications']['corrected'] = (clone $oldNotifications)->delete();

        return $result;
    }

    private function finishedWithPendingQuery(): Builder
    {
        return Fixture::query()
            ->where('fixtures.status', FixtureStatus::Finished->value)
            ->whereHas('predictions', fn (Builder $query) => $query
                ->whereDoesntHave('result')
                ->orWhereHas('result', fn (Builder $result) => $result->where('status', PredictionStatus::Pending->value)));
    }

    /**
     * @return Collection<int, Prediction>
     */
    private function historyMismatchCandidates(): Collection
    {
        return Prediction::query()
            ->with(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result', 'history'])
            ->where('is_recommended', true)
            ->get();
    }

    private function repairHistory(Prediction $prediction): bool
    {
        $history = PredictionHistory::query()
            ->where('prediction_id', $prediction->id)
            ->first() ?? new PredictionHistory(['prediction_id' => $prediction->id]);

        if ($history->exists && $history->status?->isSettled()) {
            return false;
        }

        $prediction->refresh();
        $prediction->loadMissing(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result']);
        $fixture = $prediction->fixture;
        $result = $prediction->result;

        $history->fill([
            'fixture_id' => $fixture->id,
            'league_id' => $fixture->league_id,
            'sport' => $fixture->sport ?: ($fixture->league->sport ?? 'football'),
            'fixture_label' => $fixture->fixtureLabel(),
            'league_name' => $fixture->league->name,
            'market_name' => $prediction->market->name,
            'market_category' => $prediction->market->category,
            'outcome_label' => $prediction->outcome_label,
            'probability' => $prediction->probability,
            'confidence' => $prediction->confidence->value,
            'status' => $result?->status?->value ?? PredictionStatus::Pending->value,
            'kickoff_at' => $fixture->kickoff_at,
            'settled_at' => $result?->resolved_at,
            'snapshot' => [
                'fixture' => $fixture->fixtureLabel(),
                'league' => $fixture->league->name,
                'market' => $prediction->market->name,
                'market_code' => $prediction->market->code,
                'prediction' => $prediction->outcome_label,
                'outcome_code' => $prediction->outcome_code,
                'probability' => (float) $prediction->probability,
                'confidence' => $prediction->confidence->value,
                'model_version' => $prediction->model_version,
                'actual_outcome' => $result?->actual_outcome,
            ],
        ])->save();

        return true;
    }
}
