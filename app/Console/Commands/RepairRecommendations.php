<?php

namespace App\Console\Commands;

use App\Services\Prediction\PredictionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:repair-recommendations {--dry-run : Report without changing anything}')]
#[Description('Rebuild unlocked recommended picks from model probabilities and prune stale pending history.')]
class RepairRecommendations extends Command
{
    public function handle(PredictionService $predictions): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $predictions->repairUnlockedRecommendations(! $dryRun);

        $this->table(
            ['Fixtures scanned', 'Recommendation changes', 'Recommended', 'Cleared', 'Unsupported predictions removed', 'Stale pending history removed'],
            [[
                $result['fixtures'],
                $result['changed_predictions'],
                $result['recommended'],
                $result['cleared'],
                $result['removed_predictions'],
                $result['stale_pending_history'],
            ]],
        );

        if ($dryRun) {
            $this->warn('Dry run: no recommendations or history rows were changed.');
        } else {
            $this->info('Recommendations repaired. Published picks now follow the model favourite.');
        }

        return self::SUCCESS;
    }
}
