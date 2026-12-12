<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['fixture_id', 'prediction_market_id', 'user_id', 'outcome_code'])]
class StadiumPrediction extends Model
{
    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(PredictionMarket::class, 'prediction_market_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
