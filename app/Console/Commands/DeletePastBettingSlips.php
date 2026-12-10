<?php

namespace App\Console\Commands;

use App\Models\BettingSlip;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:delete-past-slips {--dry-run : Report what would be deleted without changing anything}')]
#[Description('Delete private betting slips once every match on the slip has kicked off.')]
class DeletePastBettingSlips extends Command
{
    public function handle(): int
    {
        $now = now();
        $dryRun = (bool) $this->option('dry-run');
        $count = 0;

        BettingSlip::query()
            ->whereHas('selections')
            ->whereDoesntHave('selections.fixture', fn ($query) => $query->where('kickoff_at', '>', $now))
            ->select('id')
            ->chunkById(100, function ($slips) use ($dryRun, &$count): void {
                $ids = $slips->pluck('id')->all();

                if ($ids === []) {
                    return;
                }

                if ($dryRun) {
                    $this->line('Would delete slips: #'.implode(', #', $ids));
                } else {
                    BettingSlip::query()->whereIn('id', $ids)->delete();
                }

                $count += count($ids);
            });

        $this->info(($dryRun ? 'Dry run: ' : '')."{$count} past slip(s) ".($dryRun ? 'found' : 'deleted').'.');

        return self::SUCCESS;
    }
}
