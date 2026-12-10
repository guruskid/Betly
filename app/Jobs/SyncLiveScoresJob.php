<?php

namespace App\Jobs;

use App\Services\Football\FootballDataService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SyncLiveScoresJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    public function handle(FootballDataService $football): void
    {
        if (! $football->isConfigured()) {
            return;
        }

        $result = $football->syncLiveFixtures();

        Log::info('Live football scores synced', $result);
    }
}
