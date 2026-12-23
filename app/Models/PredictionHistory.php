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
        $freeMarkets = config('plans.free_markets', []);
        $fixture->loadMissing(['predictions.market']);
        $best = $fixture->bestPrediction();

        if ($best === null || ! in_array($best->market?->code, $freeMarkets, true)) {
            $best = $fixture->predictions
                ->filter(fn ($prediction): bool => $prediction->is_recommended
                    && in_array($prediction->market?->code, $freeMarkets, true))
                ->sortByDesc('probability')
                ->first();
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
