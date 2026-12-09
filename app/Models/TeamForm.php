<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id', 'league_id', 'fixture_id', 'opponent_id', 'played_at', 'is_home',
    'result', 'goals_for', 'goals_against', 'points', 'xg_for', 'xg_against',
])]
class TeamForm extends Model
{
    protected $table = 'team_form';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'played_at' => 'datetime',
            'is_home' => 'boolean',
            'xg_for' => 'decimal:2',
            'xg_against' => 'decimal:2',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}
