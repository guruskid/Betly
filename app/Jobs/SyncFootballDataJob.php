<?php

namespace App\Jobs;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\Football\FootballDataService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SyncFootballDataJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 180;

    public function handle(FootballDataService $football): void
    {
        if (! $football->isConfigured()) {
            Log::info('Football sync skipped: no provider credentials configured (demo mode).');

            return;
        }

        $upcoming = $football->syncFixtures(1, 7);
        $live = $football->syncLiveFixtures();

        // Enrich a small, prioritised set of fixtures without burning the provider quota.
        $completed = Fixture::query()
            ->where('status', FixtureStatus::Finished->value)
            ->whereNotNull('provider_id')
            ->where('kickoff_at', '>=', now()->subDay())
            ->whereDoesntHave('statistics')
            ->limit(5)
            ->get();

        $upcomingDetails = Fixture::query()
            ->upcoming()
            ->whereNotNull('provider_id')
            ->where('kickoff_at', '<=', now()->addDay())
            ->limit(15)
            ->get()
            ->filter(fn (Fixture $fixture): bool => empty($fixture->external_payload['consensus_odds']))
            ->take(5);

        $completed->concat($upcomingDetails)
            ->unique('id')
            ->each(fn (Fixture $fixture) => $football->syncFixtureDetails($fixture));

        Log::info('Football data synced', [
            'upcoming_created' => $upcoming['fixtures'],
            'upcoming_updated' => $upcoming['updated'],
            'live_created' => $live['fixtures'],
            'live_updated' => $live['updated'],
        ]);
    }
}
