<?php

namespace App\Models;

use App\Enums\PredictionConfidence;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'fixture_id', 'prediction_market_id', 'model_version', 'outcome_code', 'outcome_label',
    'probability', 'confidence', 'explanation', 'odds', 'implied_probability', 'value_edge',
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

    public function scopeForUpcoming(Builder $query): Builder
    {
        return $query->whereHas('fixture', fn (Builder $fixture) => $fixture->upcoming());
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
