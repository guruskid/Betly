<?php

namespace App\Console\Commands;

use App\Models\StadiumPost;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:prune-stadium {--days=14 : Delete live reactions older than this many days}')]
#[Description('Delete old live reactions so the Stadium reaction stream stays bounded.')]
class PruneStadium extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        $deleted = StadiumPost::query()
            ->reactions()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Removed {$deleted} reactions older than {$days} days.");

        return self::SUCCESS;
    }
}
