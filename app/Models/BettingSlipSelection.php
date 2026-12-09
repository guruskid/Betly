<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'betting_slip_id', 'prediction_id', 'fixture_id', 'home_team_name', 'away_team_name',
    'league_name', 'market_name', 'outcome_label', 'probability', 'odds', 'kickoff_at', 'sort_order',
])]
class BettingSlipSelection extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'probability' => 'decimal:2',
            'odds' => 'decimal:3',
            'kickoff_at' => 'datetime',
        ];
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(BettingSlip::class, 'betting_slip_id');
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(Prediction::class);
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}
