<?php

namespace App\Models;

use App\Enums\PredictionConfidence;
use App\Services\Bookmakers\BookmakerManager;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'fixture_id', 'prediction_market_id', 'model_version', 'outcome_code', 'outcome_label',
    'probability', 'line', 'predicted_value', 'residual_std', 'confidence', 'data_quality', 'explanation', 'odds', 'implied_probability', 'value_edge',
    'is_recommended', 'is_experimental', 'generated_at', 'locked_at',
])]
class Prediction extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'probability' => 'decimal:2',
            'line' => 'float',
            'predicted_value' => 'float',
            'residual_std' => 'float',
            'data_quality' => 'float',
            'odds' => 'decimal:3',
            'implied_probability' => 'decimal:2',
            'value_edge' => 'decimal:2',
            'confidence' => PredictionConfidence::class,
            'is_recommended' => 'boolean',
            'is_experimental' => 'boolean',
            'generated_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(PredictionMarket::class, 'prediction_market_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(PredictionResult::class);
    }

    public function history(): HasOne
    {
        return $this->hasOne(PredictionHistory::class);
    }

    public function savedBy(): HasMany
    {
        return $this->hasMany(SavedPrediction::class);
    }

    public function fairOdds(): ?float
    {
        $probability = (float) $this->probability;

        return $probability > 0 ? round(100 / $probability, 2) : null;
    }

    public function hasValue(): bool
    {
        return $this->value_edge !== null && (float) $this->value_edge > 0;
    }

    public function scopeRecommended(Builder $query): Builder
    {
        return $query->where('is_recommended', true);
    }

    /**
     * Keep outputs the engine had enough recent form to support.
     *
     * A missing score comes from older engine versions and stays visible so a
     * deploy does not blank the whole board. A present score below the floor is
     * a league-average guess and must not surface as a pick.
     */
    public function scopeReliableData(Builder $query): Builder
    {
        if (! static::hasDataQualityColumn()) {
            return $query;
        }

        $minimum = (float) config('betly.minimum_data_quality', 0.25);

        return $query->where(function (Builder $inner) use ($minimum): void {
            $inner->whereNull('data_quality')->orWhere('data_quality', '>=', $minimum);
        });
    }

    /**
     * Whether the quality column exists yet.
     *
     * Deploys here are `git pull` plus a cache clear, so a migration can lag
     * behind the code. Guarding the query keeps the board up instead of
     * throwing "unknown column" while the schema catches up.
     */
    public static function hasDataQualityColumn(): bool
    {
        return (bool) Cache::remember(
            'predictions:has_data_quality',
            now()->addMinutes(5),
            fn (): bool => Schema::hasColumn('predictions', 'data_quality'),
        );
    }

    public function hasReliableData(): bool
    {
        return $this->data_quality === null
            || (float) $this->data_quality >= (float) config('betly.minimum_data_quality', 0.25);
    }

    public function scopeForUpcoming(Builder $query): Builder
    {
        return $query->whereHas('fixture', fn (Builder $fixture) => $fixture->upcoming());
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * Whether this pick can be added to a slip and turned into a direct
     * bookmaker code today (market supported by a bookmaker that lists the
     * fixture, inside the listing window).
     */
    public function isDirectlyBookable(?Fixture $fixture = null): bool
    {
        $fixture ??= $this->relationLoaded('fixture') ? $this->getRelation('fixture') : $this->fixture;
        $market = $this->relationLoaded('market') ? $this->getRelation('market') : $this->market;
        $marketCode = $market?->code;

        if (! $fixture instanceof Fixture || ! is_string($marketCode) || $marketCode === '') {
            return false;
        }

        return app(BookmakerManager::class)->supportsDirectSelection(
            $fixture,
            $marketCode,
            $this->outcome_code,
            $this->line,
        );
    }
}
