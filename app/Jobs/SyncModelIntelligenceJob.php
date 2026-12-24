<?php

namespace App\Jobs;

use App\Services\Intelligence\ModelIntelligenceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncModelIntelligenceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function handle(ModelIntelligenceService $intelligence): void
    {
        try {
            $result = $intelligence->syncAll();

            Log::info('Model intelligence registry synced', $result);
        } catch (Throwable $exception) {
            Log::error('Model intelligence sync job failed', ['error' => $exception->getMessage()]);
        }
    }
}
