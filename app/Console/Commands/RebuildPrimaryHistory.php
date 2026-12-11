<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Models\PredictionHistory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:rebuild-primary-history')]
#[Description('Rebuild the one-primary-pick-per-fixture flag used by Results.')]
class RebuildPrimaryHistory extends Command
{
    public function handle(): int
    {
        $fixtures = Fixture::query()
            ->whereHas('predictionHistory')
            ->with(['predictions.market', 'recommendedPredictions.market'])
            ->orderBy('id');

        $count = 0;

        $fixtures->chunkById(100, function ($chunk) use (&$count): void {
            foreach ($chunk as $fixture) {
                PredictionHistory::markPrimaryForFixture($fixture, false);
                PredictionHistory::markPrimaryForFixture($fixture, true);
                $count++;
            }
        });

        $this->info("Rebuilt primary history for {$count} fixture(s).");

        return self::SUCCESS;
    }
}
