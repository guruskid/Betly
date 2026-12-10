<?php

namespace App\Console\Commands;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:expire-booking-codes {--dry-run : Report what would be removed without changing anything}')]
#[Description('Delete confirmed booking codes once the first selection has kicked off.')]
class ExpireBookingCodes extends Command
{
    public function handle(): int
    {
        $now = now();
        $dryRun = (bool) $this->option('dry-run');
        $slips = 0;
        $codes = 0;

        BettingSlip::query()
            ->where(function ($query): void {
                $query->whereNotNull('code')->orWhereHas('bookingCodes');
            })
            ->whereHas('selections.fixture', fn ($query) => $query->where('kickoff_at', '<=', $now))
            ->with('selections.fixture')
            ->chunkById(100, function ($batch) use ($now, $dryRun, &$slips, &$codes): void {
                foreach ($batch as $slip) {
                    $firstKickoff = $slip->selections
                        ->map(fn ($selection) => $selection->fixture?->kickoff_at ?? $selection->kickoff_at)
                        ->filter()
                        ->min();

                    if ($firstKickoff === null || $firstKickoff->isFuture()) {
                        continue;
                    }

                    $slips++;

                    if ($dryRun) {
                        $codes += $slip->bookingCodes()->count();
                        $this->line("Would clear slip #{$slip->id} (first kick-off {$firstKickoff->format('d M Y, H:i')}).");

                        continue;
                    }

                    $codes += $slip->bookingCodes()->delete();

                    $slip->forceFill([
                        'code' => null,
                        'code_status' => BookingCodeStatus::Unavailable,
                        'meta' => array_merge($slip->meta ?? [], [
                            'booking_message' => 'The booking code was removed because the first match on this slip has kicked off.',
                            'code_deleted_at' => $now->toIso8601String(),
                            'code_deleted_reason' => 'first_fixture_started',
                        ]),
                    ])->save();
                }
            });

        $this->info(($dryRun ? 'Dry run: ' : '')."{$slips} slip(s) cleared, {$codes} booking code record(s) removed.");

        return self::SUCCESS;
    }
}
