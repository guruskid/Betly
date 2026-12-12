<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Services\Prediction\PredictionService;
use App\Services\Prediction\TrainingDatasetBuilder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('betly:backtest-ai {--real-only : Exclude the bundled demo fixtures} {--since= : Only use matches since YYYY-MM-DD} {--folds=4 : Walk-forward folds}')]
#[Description('Run a leakage-safe walk-forward backtest without changing the production model.')]
class BacktestPredictionModel extends Command
{
    public function handle(TrainingDatasetBuilder $datasetBuilder, PredictionService $predictions): int
    {
        @set_time_limit(0);

        $this->info('Building historical dataset for walk-forward backtest...');
        $dataset = $datasetBuilder->build(
            ! $this->option('real-only'),
            $this->option('since') ? (string) $this->option('since') : null,
        );
        $count = count($dataset['matches']);

        if ($count < 30) {
            Log::warning('AI model backtest skipped: not enough historical matches', ['samples' => $count]);
            $this->error("Only {$count} historical matches are available. At least 30 are required.");

            return self::FAILURE;
        }

        $this->info("Sending {$count} matches to the backtest engine...");

        try {
            $json = json_encode(
                [
                    'matches' => $dataset['matches'],
                    'folds' => max(2, min(8, (int) $this->option('folds'))),
                ],
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
            );

            unset($dataset);

            $result = $predictions->backtestEncoded($json);

            unset($json);
        } catch (Throwable $exception) {
            Log::error('AI model backtest failed', ['error' => $exception->getMessage()]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $rows = [];

        foreach ($result['folds'] ?? [] as $fold) {
            $rows[] = [
                $fold['fold'] ?? '—',
                $fold['train_samples'] ?? '—',
                $fold['test_samples'] ?? '—',
                $fold['outcome_accuracy'] ?? '—',
                $fold['outcome_log_loss'] ?? '—',
                $fold['poisson_log_loss'] ?? '—',
                $fold['goals_mae'] ?? '—',
                $fold['poisson_goals_mae'] ?? '—',
                $fold['brier_score'] ?? '—',
                $fold['poisson_brier_score'] ?? '—',
            ];
        }

        $this->table(
            ['Fold', 'Train', 'Test', 'Accuracy', 'ML log loss', 'Poisson log loss', 'Goal MAE', 'Poisson MAE', 'ML Brier', 'Poisson Brier'],
            $rows,
        );

        $aggregate = $result['aggregate'] ?? [];
        $this->table(
            ['Metric', 'Value'],
            [
                ['Test samples', $aggregate['test_samples'] ?? '—'],
                ['Outcome accuracy', $aggregate['outcome_accuracy'] ?? '—'],
                ['ML log loss', $aggregate['outcome_log_loss'] ?? '—'],
                ['Poisson log loss', $aggregate['poisson_log_loss'] ?? '—'],
                ['ML goal MAE', $aggregate['goals_mae'] ?? '—'],
                ['Poisson goal MAE', $aggregate['poisson_goals_mae'] ?? '—'],
                ['ML Brier score', $aggregate['brier_score'] ?? '—'],
                ['Poisson Brier score', $aggregate['poisson_brier_score'] ?? '—'],
            ],
        );

        SystemSetting::put('ai.last_backtest_at', now()->toIso8601String(), 'datetime', 'ai');
        SystemSetting::put('ai.last_backtest_result', json_encode($aggregate), 'json', 'ai');

        Log::info('AI model backtest completed', [
            'samples' => $result['samples'] ?? $count,
            'folds' => count($result['folds'] ?? []),
            'aggregate' => $aggregate,
        ]);

        $this->info($result['message'] ?? 'Backtest completed.');

        return self::SUCCESS;
    }
}
