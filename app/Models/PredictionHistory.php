<?php

namespace App\Models;

use App\Enums\PredictionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'prediction_id', 'fixture_id', 'league_id', 'sport', 'fixture_label', 'league_name',
    'market_name', 'market_category', 'outcome_label', 'probability', 'confidence',
    'status', 'is_backtest', 'is_primary', 'kickoff_at', 'settled_at', 'snapshot',
])]
class PredictionHistory extends Model
{
    protected $table = 'prediction_history';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sport' => 'football',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PredictionStatus::class,
            'is_backtest' => 'boolean',
            'is_primary' => 'boolean',
            'kickoff_at' => 'datetime',
            'settled_at' => 'datetime',
            'snapshot' => 'array',
        ];
    }

    public static function markPrimaryForFixture(Fixture $fixture, bool $isBacktest = false): void
    {
        $fixture->loadMissing(['predictions.market', 'predictions.result', 'recommendedPredictions.market', 'recommendedPredictions.result']);
        $best = $fixture->bestPrediction();

        if ($best === null) {
            $best = $fixture->predictions
                ->filter(fn ($prediction): bool => $prediction->is_recommended && $prediction->hasReliableData())
                ->sortByDesc('probability')
                ->first();
        }

        // A fixture can publish picks whose data is missing after full time
        // (for example a half-time market when the provider omits the HT
        // score). Those settle as void; they must not replace a decided pick
        // as the headline result.
        if ($best !== null && in_array($best->result?->status?->value, ['void', 'pending'], true)) {
            $decided = $fixture->predictions
                ->filter(fn ($prediction): bool => $prediction->is_recommended
                    && $prediction->hasReliableData()
                    && ! Fixture::isNoveltyMarket($prediction->market?->code)
                    && in_array($prediction->result?->status?->value, ['won', 'lost'], true))
                ->sortByDesc('probability')
                ->first();

            if ($decided !== null) {
                $best = $decided;
            }
        }

        static::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_backtest', $isBacktest)
            ->update(['is_primary' => false]);

        if ($best) {
            static::query()
                ->where('prediction_id', $best->id)
                ->where('is_backtest', $isBacktest)
                ->update(['is_primary' => true]);
        }

        if (! static::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_backtest', $isBacktest)
            ->where('is_primary', true)
            ->exists()) {
            static::query()
                ->where('fixture_id', $fixture->id)
                ->where('is_backtest', $isBacktest)
                ->orderByDesc('probability')
                ->orderBy('id')
                ->first()
                ?->update(['is_primary' => true]);
        }
    }

    /**
     * Remove pending archive rows whose prediction is no longer the model's
     * recommended outcome for that market. Without this a refresh that moves
     * the favourite leaves an orphaned pending pick that can never settle.
     */
    public static function pruneStalePendingForFixture(Fixture $fixture): int
    {
        return static::query()
            ->where('fixture_id', $fixture->id)
            ->where('status', PredictionStatus::Pending->value)
            ->whereNotNull('prediction_id')
            ->whereHas('prediction', fn ($query) => $query->where('is_recommended', false))
            ->delete();
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(Prediction::class);
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }
}
