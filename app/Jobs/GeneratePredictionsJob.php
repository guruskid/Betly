<?php

namespace App\Jobs;

use App\Services\Prediction\PredictionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class GeneratePredictionsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    public function handle(PredictionService $predictions): void
    {
        try {
            $result = $predictions->generateForUpcoming((int) config('betly.batch_size', 12) * 4);
        } catch (\Throwable $exception) {
            Log::error('Prediction generation job failed', ['error' => $exception->getMessage()]);

            throw $exception;
        }

        Log::info('AI predictions generated', [
            'fixtures' => $result['fixtures'],
            'predictions' => $result['predictions'],
            'errors' => count($result['errors']),
        ]);
    }
}
