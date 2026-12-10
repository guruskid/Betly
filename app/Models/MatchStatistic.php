<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'fixture_id', 'team_id', 'is_home', 'possession', 'shots', 'shots_on_target',
    'shots_off_target', 'corners', 'yellow_cards', 'red_cards', 'fouls', 'offsides',
    'xg', 'passes', 'pass_accuracy', 'saves', 'tackles', 'tackle_success',
])]
class MatchStatistic extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_home' => 'boolean',
            'xg' => 'decimal:2',
            'pass_accuracy' => 'decimal:2',
            'tackle_success' => 'decimal:2',
        ];
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
