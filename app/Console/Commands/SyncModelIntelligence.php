<?php

namespace App\Console\Commands;

use App\Services\Intelligence\ModelIntelligenceService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:model-intelligence-sync {--monitoring : Also refresh model monitoring snapshots and live feedback}')]
#[Description('Mirror the Python Model Intelligence registry, comparisons, ensembles and deployments into Laravel.')]
class SyncModelIntelligence extends Command
{
    public function handle(ModelIntelligenceService $intelligence): int
    {
        try {
            $result = $intelligence->syncAll();
        } catch (Throwable $exception) {
            $this->error('Registry sync failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Models', 'Comparisons', 'Deployments', 'Ensembles', 'Errors'], [[
            $result['models'],
            $result['comparisons'],
            $result['deployments'],
            $result['ensembles'],
            count($result['errors']),
        ]]);

        foreach ($result['errors'] as $error) {
            $this->warn($error);
        }

        if ($this->option('monitoring')) {
            $monitoring = $intelligence->syncMonitoring();
            $this->info("Monitoring snapshots: {$monitoring['snapshots']}; feedback models: {$monitoring['feedback_models']}.");

            foreach ($monitoring['errors'] as $error) {
                $this->warn($error);
            }
        }

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
