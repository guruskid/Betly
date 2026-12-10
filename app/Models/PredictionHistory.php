<?php

namespace App\Models;

use App\Enums\PredictionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'prediction_id', 'fixture_id', 'league_id', 'fixture_label', 'league_name',
    'market_name', 'market_category', 'outcome_label', 'probability', 'confidence',
    'status', 'is_backtest', 'kickoff_at', 'settled_at', 'snapshot',
])]
class PredictionHistory extends Model
{
    protected $table = 'prediction_history';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PredictionStatus::class,
            'is_backtest' => 'boolean',
            'kickoff_at' => 'datetime',
            'settled_at' => 'datetime',
            'snapshot' => 'array',
        ];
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
