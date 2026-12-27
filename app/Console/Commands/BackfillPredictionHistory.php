<?php

namespace App\Console\Commands;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Services\Prediction\FixtureFeatureBuilder;
use App\Services\Prediction\PredictionEngineClient;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

#[Signature('betly:backfill-history {--days=90 : Look back this many days} {--from= : Explicit start date YYYY-MM-DD} {--limit=3000 : Maximum fixtures to score} {--league= : Limit to a league id} {--all : Ignore the date window} {--dry-run : Count the fixtures without writing}')]
#[Description('Score finished matches with the current model and archive them as backtest history.')]
class BackfillPredictionHistory extends Command
{
    public function handle(
        FixtureFeatureBuilder $features,
        PredictionEngineClient $client,
        PredictionSettlementService $settlement,
    ): int {
        @set_time_limit(0);

        $fixtures = $this->fixtures();

        if ($fixtures->isEmpty()) {
            $this->info('No finished matches need history.');

            return self::SUCCESS;
        }

        $this->info('Fixtures to score: '.$fixtures->count());

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $scored = 0;
        $settled = 0;
        $failed = 0;

        $fixtures->chunk(50)->each(function (Collection $chunk) use ($features, $client, $settlement, &$scored, &$settled, &$failed): void {
            $payloads = [];

            foreach ($chunk as $fixture) {
                try {
                    // Standings as of today would leak the future into a past match.
                    $payloads[$fixture->id] = $features->build($fixture, null, null, false);
                } catch (Throwable $exception) {
                    $failed++;
                    $this->warn('Features failed for #'.$fixture->id.': '.$exception->getMessage());
                }
            }

            if ($payloads === []) {
                return;
            }

            try {
                $response = $client->predict(array_values($payloads));
            } catch (Throwable $exception) {
                $failed += count($payloads);
                $this->warn('Engine call failed: '.$exception->getMessage());

                return;
            }

            foreach ($response['predictions'] ?? [] as $payload) {
                $fixture = $chunk->firstWhere('id', (int) ($payload['fixture_id'] ?? 0));

                if (! $fixture) {
                    continue;
                }

                $ids = $this->storeRecommended($fixture, $payload);
                $scored++;

                if ($settlement->settleFixture($fixture, false) > 0) {
                    $settled++;
                    PredictionHistory::query()->whereIn('prediction_id', $ids)->update(['is_backtest' => true]);
                }
            }

            $this->output->write('.');
        });

        $this->newLine(2);
        $this->table(
            ['Scored fixtures', 'Settled fixtures', 'Failures', 'History rows'],
            [[$scored, $settled, $failed, PredictionHistory::query()->where('is_backtest', true)->count()]],
        );

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Fixture>
     */
    private function fixtures(): Collection
    {
        $query = Fixture::query()
            ->where('status', 'finished')
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->whereDoesntHave('predictions', fn ($predictions) => $predictions->whereHas('result'))
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderByDesc('kickoff_at')
            ->limit((int) $this->option('limit'));

        if ($this->option('league')) {
            $query->where('league_id', (int) $this->option('league'));
        }

        if (! $this->option('all')) {
            $from = $this->option('from')
                ? Carbon::parse((string) $this->option('from'))
                : now()->subDays((int) $this->option('days'));

            $query->where('kickoff_at', '>=', $from);
        }

        return $query->get();
    }

    /**
     * Persist only the model's top pick for each market, which is what the
     * history table archives. Storing every outcome would multiply the row
     * count twelve-fold for no extra history.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, int>
     */
    private function storeRecommended(Fixture $fixture, array $payload): array
    {
        $ids = [];
        $modelVersion = (string) ($payload['model_version'] ?? 'unknown');
        $experimental = (bool) ($payload['experimental'] ?? true);

        $neverRecommendMarkets = (array) config('betly.never_recommend_markets', []);
        $neverRecommendOutcomes = (array) config('betly.never_recommend_outcomes', []);

        foreach ($payload['markets'] ?? [] as $marketPayload) {
            $marketCode = (string) ($marketPayload['code'] ?? '');
            $market = PredictionMarket::query()->where('code', $marketCode)->first();

            if (! $market || ! $market->is_active) {
                continue;
            }

            if (in_array($marketCode, $neverRecommendMarkets, true)) {
                continue;
            }

            $best = collect($marketPayload['outcomes'] ?? [])
                ->filter(fn (array $outcome): bool => (float) ($outcome['probability'] ?? 0) > 0)
                ->sortByDesc('probability')
                ->first();

            if (! is_array($best)) {
                continue;
            }

            $outcomeCode = (string) $best['code'];

            if (in_array($outcomeCode, (array) ($neverRecommendOutcomes[$marketCode] ?? []), true)) {
                continue;
            }

            $prediction = Prediction::query()->updateOrCreate(
                [
                    'fixture_id' => $fixture->id,
                    'prediction_market_id' => $market->id,
                    'outcome_code' => $outcomeCode,
                ],
                [
                    'model_version' => $modelVersion,
                    'outcome_label' => (string) $best['label'],
                    'probability' => round((float) $best['probability'], 2),
                    'confidence' => PredictionConfidence::tryFrom((string) ($best['confidence'] ?? 'low')) ?? PredictionConfidence::Low,
                    'explanation' => (string) ($best['explanation'] ?? 'Statistical model output.'),
                    'is_recommended' => true,
                    'is_experimental' => $experimental,
                    'generated_at' => now(),
                ],
            );

            $ids[] = $prediction->id;
        }

        return $ids;
    }
}
