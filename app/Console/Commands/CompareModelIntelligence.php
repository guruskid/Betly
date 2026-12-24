<?php

namespace App\Console\Commands;

use App\Services\Intelligence\ModelRegistryService;
use App\Services\Prediction\PredictionEngineClient;
use App\Services\Prediction\TrainingDatasetBuilder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('betly:compare-models {--sport=football : Sport key} {--market=match_result : Market code} {--algorithms= : Comma separated algorithm keys} {--folds=4 : Walk-forward folds} {--real-only : Exclude demo fixtures} {--since= : Only use matches since YYYY-MM-DD}')]
#[Description('Compare algorithms for one sport and market using leakage-safe walk-forward validation.')]
class CompareModelIntelligence extends Command
{
    public function handle(
        TrainingDatasetBuilder $datasets,
        PredictionEngineClient $client,
        ModelRegistryService $registry,
    ): int {
        @set_time_limit(0);

        $sport = strtolower(trim((string) $this->option('sport'))) ?: 'football';
        $market = strtolower(trim((string) $this->option('market'))) ?: 'match_result';
        $algorithms = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('algorithms')))));
        $folds = max(2, min(8, (int) $this->option('folds')));

        $this->info("Building comparison dataset for {$sport}/{$market}...");
        $dataset = $datasets->build(
            ! $this->option('real-only'),
            $this->option('since') ? (string) $this->option('since') : null,
            $sport,
        );
        $samples = count($dataset['matches']);

        if ($samples < 20) {
            $this->error("Only {$samples} historical matches are available for {$sport}. At least 20 are required.");

            return self::FAILURE;
        }

        try {
            $payload = [
                'sport' => $sport,
                'market' => $market,
                'algorithms' => $algorithms === [] ? null : $algorithms,
                'matches' => $dataset['matches'],
                'folds' => $folds,
            ];
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            unset($dataset, $payload);
            $response = $client->compareModelsEncoded($json);
            unset($json);
        } catch (Throwable $exception) {
            Log::error('Model comparison failed', ['sport' => $sport, 'market' => $market, 'error' => $exception->getMessage()]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $comparison = $response['comparison'] ?? [];
        if (! is_array($comparison) || $comparison === []) {
            $this->error('The engine returned no comparison data.');

            return self::FAILURE;
        }

        $registry->syncComparison($comparison);

        $rows = [];
        foreach (($comparison['algorithms'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $metrics = is_array($entry['metrics'] ?? null) ? $entry['metrics'] : [];
            $rows[] = [
                $entry['rank'] ?? '—',
                $entry['algorithm'] ?? '—',
                ($entry['available'] ?? false) ? 'yes' : 'no',
                $metrics['samples'] ?? '—',
                $metrics['log_loss'] ?? '—',
                $metrics['brier_score'] ?? '—',
                $metrics['mae'] ?? '—',
                $metrics['rmse'] ?? '—',
                $metrics['calibration_error'] ?? '—',
                $entry['error'] ?? '',
            ];
        }

        $this->table(
            ['Rank', 'Algorithm', 'Available', 'Samples', 'Log loss', 'Brier', 'MAE', 'RMSE', 'ECE', 'Error'],
            $rows,
        );
        $this->info('Best algorithm: '.($comparison['best_algorithm'] ?? 'none')." on {$samples} matches.");

        return self::SUCCESS;
    }
}
