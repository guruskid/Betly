<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'fixture_id', 'team_id', 'player_name', 'player_key', 'position',
    'shirt_number', 'is_starter', 'is_captain', 'mins_played', 'source',
])]
class FixtureLineup extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_starter' => 'boolean',
            'is_captain' => 'boolean',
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

    /**
     * Stable identity for a player across feeds ("B. White" / "Ben White").
     */
    public static function keyFor(string $name): string
    {
        $value = Str::ascii($name);
        $value = Str::lower($value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }
}
