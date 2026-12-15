<?php

namespace App\Jobs;

use App\Models\Fixture;
use App\Services\Prediction\PredictionAnalysisService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Reviews one fixture with the local Qwen3 model.
 *
 * Runs on the dedicated `ai` queue with a single worker, so a review backlog
 * never delays prediction generation or settlement. The job is also unique per
 * fixture and the engine enforces an Ollama concurrency of one, so duplicate
 * dispatches cannot stack CPU-bound calls. Service-level failures are caught
 * and stored as deterministic fallbacks, which means only unexpected errors
 * retry here.
 */
class GeneratePredictionAnalysisJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 360;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $fixtureId) {}

    public function uniqueId(): string
    {
        return 'prediction-analysis:'.$this->fixtureId;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(PredictionAnalysisService $analysis): void
    {
        $fixture = Fixture::query()->find($this->fixtureId);

        if (! $fixture) {
            return;
        }

        $analysis->analyse($fixture);
    }

    public function failed(Throwable $exception): void
    {
        // The service already records a safe error. Avoid logging request data
        // or model output, which may contain user-visible fixture details.
        report($exception);
    }
}
