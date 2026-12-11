<?php

namespace App\Console\Commands;

use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Services\Football\EspnStatsService;
use App\Services\Football\SportApiService;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('betly:repair-settlements {--days=14 : Look back this many days} {--limit=100 : Maximum fixtures per run} {--fixture= : Repair one fixture id} {--dry-run : Report without changing anything}')]
#[Description('Fetch missing half-time scores/statistics and re-settle void predictions.')]
class RepairSettlements extends Command
{
    public function handle(
        EspnStatsService $espn,
        SportApiService $sportApi,
        PredictionSettlementService $settlement,
    ): int {
        $days = max(1, min(90, (int) $this->option('days')));
        $limit = max(1, min(500, (int) $this->option('limit')));
        $dryRun = (bool) $this->option('dry-run');

        $query = Fixture::query()
            ->where('status', 'finished')
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '>=', now()->subDays($days))
            ->whereHas('predictions', fn ($predictions) => $predictions
                ->whereHas('result', fn ($result) => $result->where('status', PredictionStatus::Void->value)))
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderByDesc('kickoff_at')
            ->limit($limit);

        if ($this->option('fixture')) {
            $query->whereKey((int) $this->option('fixture'));
        }

        $fixtures = $query->get();

        if ($fixtures->isEmpty()) {
            $this->info('No finished fixtures with void predictions need repair.');

            return self::SUCCESS;
        }

        $checked = $enriched = $reset = $resettled = $skipped = 0;

        foreach ($fixtures as $fixture) {
            $checked++;
            $changed = false;

            try {
                $changed = $espn->enrich($fixture) || $changed;
            } catch (Throwable $exception) {
                Log::warning('Settlement repair ESPN enrichment failed', [
                    'fixture_id' => $fixture->id,
                    'error' => $exception->getMessage(),
                ]);
            }

            $fixture->refresh();

            if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
                try {
                    $changed = $sportApi->enrichHalfTime($fixture) || $changed;
                } catch (Throwable $exception) {
                    Log::warning('Settlement repair half-time enrichment failed', [
                        'fixture_id' => $fixture->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            $fixture->refresh();

            if ($fixture->statistics()->count() < 2) {
                try {
                    $changed = $sportApi->enrichStatistics($fixture) || $changed;
                } catch (Throwable $exception) {
                    Log::warning('Settlement repair statistics enrichment failed', [
                        'fixture_id' => $fixture->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            $fixture->refresh();

            $voidSettledAt = PredictionHistory::query()
                ->where('fixture_id', $fixture->id)
                ->where('status', PredictionStatus::Void->value)
                ->max('settled_at');

            $dataUpdatedAt = collect([
                $fixture->updated_at,
                $fixture->statistics()->max('updated_at'),
            ])->filter()
                ->map(fn ($value): Carbon => Carbon::parse($value))
                ->sortByDesc(fn (Carbon $value): int => $value->timestamp)
                ->first();

            $dataIsNewer = $voidSettledAt !== null
                && $dataUpdatedAt !== null
                && $dataUpdatedAt->greaterThan(Carbon::parse($voidSettledAt));

            if (! $changed && ! $dataIsNewer) {
                $skipped++;

                continue;
            }

            if ($changed) {
                $enriched++;
            }

            if ($dryRun) {
                continue;
            }

            $reset += $this->resetVoidResults($fixture);
            $resettled += $settlement->settleFixture($fixture, false);
        }

        $this->table(
            ['Checked', 'Enriched', 'Void rows reset', 'Re-settled', 'Skipped'],
            [[$checked, $enriched, $reset, $resettled, $skipped]],
        );

        if ($dryRun) {
            $this->warn('Dry run: no results were changed.');
        }

        Log::info('Settlement repair completed', [
            'checked' => $checked,
            'enriched' => $enriched,
            'void_rows_reset' => $reset,
            'resettled' => $resettled,
            'skipped' => $skipped,
            'dry_run' => $dryRun,
        ]);

        return self::SUCCESS;
    }

    private function resetVoidResults(Fixture $fixture): int
    {
        $predictions = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('result', fn ($result) => $result->where('status', PredictionStatus::Void->value))
            ->with('result')
            ->get();

        foreach ($predictions as $prediction) {
            $prediction->result?->update([
                'status' => PredictionStatus::Pending,
                'actual_outcome' => null,
                'resolved_at' => null,
            ]);

            PredictionHistory::query()
                ->where('prediction_id', $prediction->id)
                ->update([
                    'status' => PredictionStatus::Pending->value,
                    'settled_at' => null,
                ]);
        }

        return $predictions->count();
    }
}
