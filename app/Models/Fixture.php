<?php

namespace App\Models;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable([
    'provider_id', 'league_id', 'home_team_id', 'away_team_id', 'kickoff_at',
    'status', 'minute', 'home_score', 'away_score', 'ht_home_score', 'ht_away_score',
    'venue', 'round', 'season', 'is_featured', 'is_demo', 'last_synced_at', 'external_payload',
])]
class Fixture extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kickoff_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'status' => FixtureStatus::class,
            'is_featured' => 'boolean',
            'is_demo' => 'boolean',
            'external_payload' => 'array',
        ];
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function statistics(): HasMany
    {
        return $this->hasMany(MatchStatistic::class);
    }

    public function lineups(): HasMany
    {
        return $this->hasMany(FixtureLineup::class);
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }

    public function predictionHistory(): HasMany
    {
        return $this->hasMany(PredictionHistory::class);
    }

    public function recommendedPredictions(): HasMany
    {
        return $this->predictions()->where('is_recommended', true);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        // Scheduled fixtures enter the window shortly before kick-off, while a
        // live or half-time match stays visible for its whole duration instead
        // of disappearing ten minutes after kick-off.
        return $query->where(function (Builder $query): void {
            $query->where(function (Builder $inner): void {
                $inner->where('kickoff_at', '>=', now()->subMinutes(10))
                    ->where('status', FixtureStatus::Scheduled->value);
            })->orWhere(function (Builder $inner): void {
                $inner->whereIn('status', [
                    FixtureStatus::Live->value,
                    FixtureStatus::Halftime->value,
                ])->whereBetween('kickoff_at', [
                    now()->subHours(8),
                    now()->addMinutes(10),
                ]);
            });
        });
    }

    /**
     * Fixtures that have not started yet. The public prediction tables use
     * this scope so an in-play or completed match never appears as a pick
     * that can still be added to a slip.
     */
    public function scopeOpenForPredictions(Builder $query): Builder
    {
        return $query->where('status', FixtureStatus::Scheduled->value)
            ->where('kickoff_at', '>', static::predictionCutoff());
    }

    /**
     * Fixtures stop taking predictions a few minutes before kick-off: a slip
     * takes time to build, and a selection that locks mid-build is wasted.
     */
    public static function predictionCutoff(): Carbon
    {
        return now()->addMinutes((int) config('football.prediction_cutoff_minutes', 5));
    }

    /**
     * Matches currently in play (live or at half-time) for the dedicated
     * live scoreboard.
     */
    public function scopeLiveNow(Builder $query): Builder
    {
        return $query->whereIn('status', [
            FixtureStatus::Live->value,
            FixtureStatus::Halftime->value,
        ])->whereBetween('kickoff_at', [
            now()->subHours(8),
            now()->addMinutes(10),
        ]);
    }

    public function scopeFinished(Builder $query): Builder
    {
        return $query->where('status', FixtureStatus::Finished->value);
    }

    /**
     * Real provider fixtures only. The bundled sample dataset uses fictional
     * clubs and can never be booked, so public feeds hide it when real data is
     * available.
     */
    public function scopeReal(Builder $query): Builder
    {
        return $query->where('is_demo', false);
    }

    public function scopeDemo(Builder $query): Builder
    {
        return $query->where('is_demo', true);
    }

    public function scopeBetween(Builder $query, mixed $from, mixed $to): Builder
    {
        return $query->whereBetween('kickoff_at', [$from, $to]);
    }

    /**
     * Finished meetings between the two sides, including duplicate team
     * records whose names are aliases of each other.
     *
     * @return Collection<int, Fixture>
     */
    public function headToHeadMatches(int $limit = 10): Collection
    {
        $this->loadMissing(['homeTeam', 'awayTeam']);

        $teams = Team::query()->get(['id', 'name']);
        $homeIds = $teams
            ->filter(fn (Team $team): bool => TeamNameMatcher::matches($team->name, $this->homeTeam->name))
            ->pluck('id')
            ->push($this->home_team_id)
            ->unique()
            ->values();
        $awayIds = $teams
            ->filter(fn (Team $team): bool => TeamNameMatcher::matches($team->name, $this->awayTeam->name))
            ->pluck('id')
            ->push($this->away_team_id)
            ->unique()
            ->values();

        return Fixture::query()
            ->whereKeyNot($this->id)
            ->where('status', FixtureStatus::Finished->value)
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where(function (Builder $query) use ($homeIds, $awayIds): void {
                $query->where(function (Builder $inner) use ($homeIds, $awayIds): void {
                    $inner->whereIn('home_team_id', $homeIds)
                        ->whereIn('away_team_id', $awayIds);
                })->orWhere(function (Builder $inner) use ($homeIds, $awayIds): void {
                    $inner->whereIn('home_team_id', $awayIds)
                        ->whereIn('away_team_id', $homeIds);
                });
            })
            ->with(['homeTeam', 'awayTeam'])
            ->latest('kickoff_at')
            ->limit($limit)
            ->get();
    }

    /**
     * The last finished match either club played before this fixture.
     */
    public function previousMatchFor(int $teamId): ?self
    {
        return static::query()
            ->whereKeyNot($this->id)
            ->where('status', FixtureStatus::Finished->value)
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '<', $this->kickoff_at)
            ->where(fn (Builder $query) => $query
                ->where('home_team_id', $teamId)
                ->orWhere('away_team_id', $teamId))
            ->with(['homeTeam', 'awayTeam'])
            ->latest('kickoff_at')
            ->first();
    }

    /**
     * W/D/L from one team's point of view.
     */
    public function resultFor(int $teamId): ?string
    {
        if ($this->home_score === null || $this->away_score === null) {
            return null;
        }

        $home = $this->home_team_id === $teamId;
        $scored = $home ? (int) $this->home_score : (int) $this->away_score;
        $conceded = $home ? (int) $this->away_score : (int) $this->home_score;

        return $scored > $conceded ? 'W' : ($scored === $conceded ? 'D' : 'L');
    }

    public function fixtureLabel(): string
    {
        return "{$this->homeTeam->name} vs {$this->awayTeam->name}";
    }

    public function scoreline(): ?string
    {
        if ($this->home_score === null || $this->away_score === null) {
            return null;
        }

        return "{$this->home_score} - {$this->away_score}";
    }

    /**
     * Bundled sample data, not a real fixture from a provider. Bookmakers
     * cannot list these, so no booking code can exist for them.
     */
    public function isSample(): bool
    {
        return (bool) ($this->is_demo || ($this->external_payload['demo'] ?? false));
    }

    public function isPredictionOpen(): bool
    {
        return $this->status->isOpenForPredictions()
            && $this->kickoff_at->isAfter(static::predictionCutoff());
    }

    public function topPrediction(): HasOne
    {
        return $this->hasOne(Prediction::class)
            ->ofMany(['probability' => 'max'], fn (Builder $query) => $query->where('is_recommended', true));
    }

    private const INSIGHTFUL_MARKETS = [
        'match_result', 'double_chance', 'btts',
        'over_under_2_5', 'over_under_3_5', 'ht_result', 'htft',
    ];

    /**
     * Markets the desk treats as worth surfacing, in probability order.
     *
     * @return array<int, string>
     */
    public static function insightfulMarkets(): array
    {
        return self::INSIGHTFUL_MARKETS;
    }

    public function bestPrediction(): ?Prediction
    {
        $predictions = $this->relationLoaded('recommendedPredictions')
            ? $this->recommendedPredictions
            : $this->recommendedPredictions()->with('market')->get();

        $active = $predictions->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active ?? true);
        $insightful = $active->filter(fn (Prediction $prediction): bool => in_array($prediction->market?->code, self::INSIGHTFUL_MARKETS, true));
        $minimum = (float) SystemSetting::get('ai.minimum_probability', 40);
        $aboveMinimum = $insightful->filter(fn (Prediction $prediction): bool => (float) $prediction->probability >= $minimum);

        $pool = $aboveMinimum->isNotEmpty() ? $aboveMinimum : ($insightful->isNotEmpty() ? $insightful : $active);

        return $pool
            ->sortByDesc(fn (Prediction $prediction): float => $this->predictionWeight($prediction))
            ->first();
    }

    public function predictionScore(): float
    {
        $prediction = $this->bestPrediction();

        return $prediction ? $this->predictionWeight($prediction) : 0.0;
    }

    private function predictionWeight(Prediction $prediction): float
    {
        $probability = (float) $prediction->probability;

        // Trim over-confident novelty lines (e.g. 98% over 0.5) so the card
        // surfaces a market that is actually useful to analyse.
        $extremityPenalty = $probability > 85 ? (($probability - 85) / 15) * 20 : 0;
        $lowPenalty = $probability < 30 ? ((30 - $probability) / 30) * 5 : 0;
        $marketBonus = match ($prediction->market?->code) {
            'match_result' => 1.0,
            'btts' => 0.4,
            'double_chance' => 0.2,
            default => 0.0,
        };

        return $this->confidenceWeight($prediction->confidence) + ($probability / 100) + $marketBonus - $extremityPenalty - $lowPenalty;
    }

    private function confidenceWeight(?PredictionConfidence $confidence): float
    {
        return match ($confidence) {
            PredictionConfidence::High => 100.0,
            PredictionConfidence::Medium => 10.0,
            default => 0.1,
        };
    }
}
