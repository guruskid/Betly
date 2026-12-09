<?php

namespace App\Console\Commands;

use App\Services\Reliability\ReconciliationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:reconcile-reliability {--apply : Apply the safe corrections instead of reporting only}')]
#[Description('Find and optionally repair prediction, subscription and notification inconsistencies.')]
class ReconcileReliability extends Command
{
    public function handle(ReconciliationService $reconciliation): int
    {
        $apply = (bool) $this->option('apply');
        $result = $reconciliation->reconcile($apply);

        $this->table(
            ['Issue', 'Found', $apply ? 'Corrected' : 'Would correct', 'Errors'],
            collect($result)
                ->map(fn (array $counts, string $issue): array => [
                    str_replace('_', ' ', ucfirst($issue)),
                    $counts['found'],
                    $apply ? $counts['corrected'] : $counts['found'],
                    $counts['errors'] ?? 0,
                ])
                ->values()
                ->all(),
        );

        $this->info($apply ? 'Reliability reconciliation applied.' : 'Dry run complete. Re-run with --apply to make changes.');

        return collect($result)->sum(fn (array $counts): int => $counts['errors'] ?? 0) > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
