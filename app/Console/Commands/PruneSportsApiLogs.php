<?php

namespace App\Console\Commands;

use App\Models\SportsApiLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:prune-sports-logs {--days=30 : Retention window in days}')]
#[Description('Delete old provider API logs so the telemetry table stays bounded.')]
class PruneSportsApiLogs extends Command
{
    public function handle(): int
    {
        $days = max(1, min(365, (int) $this->option('days')));
        $deleted = SportsApiLog::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} provider log rows older than {$days} days.");

        return self::SUCCESS;
    }
}
