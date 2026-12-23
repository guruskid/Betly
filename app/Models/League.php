<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'provider_id', 'name', 'short_name', 'country', 'sport', 'logo_url', 'season',
    'is_active', 'priority', 'external_payload',
])]
class League extends Model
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

    public function fixtures(): HasMany
    {
        return $this->hasMany(Fixture::class);
    }

    public function standings(): HasMany
    {
        return $this->hasMany(LeagueStanding::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('priority')->orderBy('name');
    }

    /**
     * Leagues for filter dropdowns, one row per competition.
     *
     * The feed registers the same competition under several providers and
     * seasons, and many unrelated competitions share a name across countries.
     * Keeping the highest-priority row per name/country avoids duplicate
     * entries while the label adds the country so the rest stay distinct.
     *
     * Each row also carries `matches_count`, scoped to the fixtures the page
     * actually lists. Pass a closure to override the default (upcoming, real
     * fixtures) with that page's scope.
     *
     * @param  (Closure(Builder): mixed)|null  $fixtureScope
     * @return Collection<int, static>
     */
    public static function filterOptions(?Closure $fixtureScope = null, ?string $sport = null): Collection
    {
        return static::query()
            ->active()
            ->when($sport !== null && $sport !== '', fn (Builder $query) => $query->where('sport', $sport))
            ->withCount(['fixtures as matches_count' => function (Builder $query) use ($fixtureScope): void {
                if ($fixtureScope !== null) {
                    $fixtureScope($query);

                    return;
                }

                $query->upcoming()->real();
            }])
            ->get(['id', 'name', 'country', 'logo_url', 'priority'])
            ->unique(fn (self $league): string => mb_strtolower(trim($league->name)).'|'.mb_strtolower(trim((string) $league->country)))
            ->values();
    }

    public function filterLabel(): string
    {
        return filled($this->country) ? $this->name.' ('.$this->country.')' : $this->name;
    }
}
