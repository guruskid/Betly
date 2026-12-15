<?php

namespace App\Console\Commands;

use App\Services\Prediction\PredictionAnalysisService;
use Illuminate\Console\Command;
use Throwable;

class QueuePredictionAnalyses extends Command
{
    protected $signature = 'betly:queue-prediction-analyses
        {--limit=10 : Maximum fixtures to inspect}
        {--force : Re-run analyses that are still inside the cache window}
        {--sync : Run the analysis inline instead of dispatching a queue job}';

    protected $description = 'Queue Qwen3 reviews for upcoming fixtures that have model predictions';

    public function handle(PredictionAnalysisService $analysis): int
    {
        if (! $analysis->enabled()) {
            $this->components->warn('AI analysis is disabled (AI_ANALYSIS_ENABLED / AI_ENGINE_ENABLED).');

            return self::SUCCESS;
        }

        $limit = max(1, min(50, (int) $this->option('limit')));
        $force = (bool) $this->option('force');
        $sync = (bool) $this->option('sync');

        $fixtures = $analysis->candidateFixtures($limit, $force);

        $queued = $failed = 0;

        foreach ($fixtures as $fixture) {
            try {
                if ($sync) {
                    $result = $analysis->analyse($fixture, $force);
                    $queued += $result !== null ? 1 : 0;
                } else {
                    $queued += $analysis->request($fixture, $force) ? 1 : 0;
                }
            } catch (Throwable $exception) {
                $failed++;
                $this->components->warn("Fixture {$fixture->id}: ".$exception->getMessage());
            }
        }

        $this->components->info("AI analysis queued: {$queued}, failed: {$failed}, inspected: {$fixtures->count()}.");

        return self::SUCCESS;
    }
}
