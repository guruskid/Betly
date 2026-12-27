<?php

namespace App\Services\Bookmakers;

use App\Enums\BettingSlipStatus;
use App\Enums\PredictionStatus;
use App\Models\BettingSlip;
use Illuminate\Support\Collection;

/**
 * Derives each slip's win/loss outcome from its settled prediction results.
 *
 * An accumulator is lost as soon as one leg loses, even while other legs are
 * still to be played. Otherwise the slip settles once every leg is resolved,
 * with void legs ignored (all-void slips settle as void).
 */
class BettingSlipSettlementService
{
    public function settlePending(): int
    {
        $settled = 0;

        BettingSlip::query()
            ->whereNotIn('status', [
                BettingSlipStatus::Won->value,
                BettingSlipStatus::Lost->value,
                BettingSlipStatus::Void->value,
            ])
            ->whereHas('selections')
            ->with(['selections.prediction.result'])
            ->chunkById(100, function (Collection $slips) use (&$settled): void {
                foreach ($slips as $slip) {
                    if ($this->settle($slip)) {
                        $settled++;
                    }
                }
            });

        return $settled;
    }

    public function settle(BettingSlip $slip): bool
    {
        $slip->loadMissing(['selections.prediction.result']);

        $statuses = $slip->selections
            ->map(fn ($selection): ?PredictionStatus => $selection->prediction?->result?->status);

        if ($statuses->isEmpty()) {
            return false;
        }

        if ($statuses->contains(PredictionStatus::Lost)) {
            return $this->mark($slip, BettingSlipStatus::Lost);
        }

        if (! $statuses->every(fn (?PredictionStatus $status): bool => $status instanceof PredictionStatus && $status->isSettled())) {
            return false;
        }

        $target = $statuses->contains(PredictionStatus::Won)
            ? BettingSlipStatus::Won
            : BettingSlipStatus::Void;

        return $this->mark($slip, $target);
    }

    private function mark(BettingSlip $slip, BettingSlipStatus $status): bool
    {
        if ($slip->status === $status && $slip->settled_at !== null) {
            return false;
        }

        $slip->forceFill([
            'status' => $status,
            'settled_at' => now(),
        ])->save();

        return true;
    }
}
