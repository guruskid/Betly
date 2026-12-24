<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'provider_id', 'name', 'short_name', 'slug', 'logo_url', 'country', 'sport',
    'founded', 'venue', 'is_active', 'external_payload',
])]
class Team extends Model
{
    use HasFactory;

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
            'is_active' => 'boolean',
            'external_payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Team $team): void {
            if (blank($team->slug)) {
                $team->slug = Str::slug($team->name).'-'.Str::lower(Str::random(4));
            }
        });
    }

    public function homeFixtures(): HasMany
    {
        return $this->hasMany(Fixture::class, 'home_team_id');
    }

    public function awayFixtures(): HasMany
    {
        return $this->hasMany(Fixture::class, 'away_team_id');
    }

    public function form(): HasMany
    {
        return $this->hasMany(TeamForm::class);
    }

    public function standings(): HasMany
    {
        return $this->hasMany(LeagueStanding::class);
    }

    public function statistics(): HasMany
    {
        return $this->hasMany(MatchStatistic::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('name');
    }

    public function scopeForSport(Builder $query, ?string $sport): Builder
    {
        return $query->when($sport !== null && $sport !== '', fn (Builder $inner) => $inner->where('sport', $sport));
    }
}
