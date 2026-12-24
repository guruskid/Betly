<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Intelligence\ModelIntelligenceService;
use App\Support\SportCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:model-intelligence-retrain {--sports=all : Sport key or comma separated sports} {--market=match_result : Market code} {--algorithms= : Comma separated algorithms} {--since= : Only use matches since YYYY-MM-DD} {--min-eval-samples= : Minimum out-of-sample predictions required for promotion}')]
#[Description('Dispatch queued challenger training for each sport without overwriting production models.')]
class RetrainModelIntelligence extends Command
{
    public function handle(ModelIntelligenceService $intelligence): int
    {
        $requested = strtolower(trim((string) $this->option('sports'))) ?: 'all';
        $sports = $requested === 'all'
            ? SportCatalog::keys()
            : array_values(array_filter(array_map('trim', explode(',', $requested))));

        $rawAlgorithms = trim((string) $this->option('algorithms'));
        $algorithms = $rawAlgorithms === ''
            ? []
            : array_values(array_filter(array_map('trim', explode(',', $rawAlgorithms))));
        $market = trim((string) $this->option('market')) ?: 'match_result';

        $dispatched = 0;

        foreach ($sports as $sport) {
            $job = $intelligence->dispatchCandidates([
                'sport' => $sport,
                'market' => $market,
                'algorithms' => $algorithms,
                'since' => $this->option('since') ?: null,
                'min_eval_samples' => $this->option('min-eval-samples') ? (int) $this->option('min-eval-samples') : null,
                'notes' => 'scheduled challenger retraining',
            ], $this->actor());

            $this->line("Dispatched training job #{$job->id} for {$sport}/{$market} ({$job->status}).");
            $dispatched++;
        }

        $this->info("Dispatched {$dispatched} challenger training job(s). Production models are never overwritten automatically.");

        return self::SUCCESS;
    }

    private function actor(): ?User
    {
        return User::query()->whereHas('role', fn ($query) => $query->where('slug', 'admin'))->first();
    }
}
