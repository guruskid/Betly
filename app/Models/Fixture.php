<?php

namespace App\Models;

use App\Enums\FixtureStatus;
use App\Services\Bookmakers\BettingSlipService;
use App\Services\Football\TeamNameKey;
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
    'venue', 'round', 'season', 'sport', 'is_featured', 'is_demo', 'last_synced_at', 'external_payload',
])]
class Fixture extends Model
{
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sport' => 'football',
    ];

    /**
     * Team ids that share the same identity, keyed by the requested team.
     *
     * @var array<int, Collection<int, int>>
     */
    private array $teamIdentityCache = [];

    /**
     * Process-wide identity lookup, invalidated by a cheap team-table
     * fingerprint. Historical dataset building resolves the same clubs
     * thousands of times; rebuilding the full name pool for every fixture made
     * training take minutes instead of seconds.
     *
     * @var array<string, array<int, array<int, int>>>
     */
    private static array $teamIdentityStatic = [];

    /** @var array<string, string> */
    private static array $teamIdentityFingerprints = [];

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

    public function analysis(): HasOne
    {
        return $this->hasOne(PredictionAnalysis::class);
    }

    public function recommendedPredictions(): HasMany
    {
        return $this->predictions()->where('is_recommended', true)->reliableData();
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

    /**
     * The live scoreboard feed: matches currently in play only. Finished
     * fixtures leave the board as soon as the final whistle is recorded.
     */
    public function scopeLiveBoard(Builder $query): Builder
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

    public function scopeForSport(Builder $query, ?string $sport): Builder
    {
        return $query->when($sport !== null && $sport !== '', fn (Builder $inner) => $inner->where('sport', $sport));
    }

    /**
     * Match fixtures by team or league name with separator-insensitive search,
     * so "Emirates Club - Dibba Al-Hisn", "Dibba Al Hisn" and
     * "Emirates Club vs Dibba Al Hisn" all find the same match.
     *
     * @return array<int, string>
     */
    public static function searchTerms(?string $search): array
    {
        $terms = preg_split('/[^\pL\pN]+/u', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = array_values(array_filter(
            $terms,
            fn (string $term): bool => ! in_array(mb_strtolower($term), ['vs', 'v', 'fc', 'afc', 'cf', 'sc'], true),
        ));

        return $terms === [] ? [trim((string) $search)] : $terms;
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (blank($search)) {
            return $query;
        }

        return $query->where(function (Builder $outer) use ($search): void {
            foreach (static::searchTerms($search) as $term) {
                $outer->where(function (Builder $inner) use ($term): void {
                    $inner->whereHas('homeTeam', fn (Builder $team) => $team->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('awayTeam', fn (Builder $team) => $team->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('league', fn (Builder $league) => $league->where('name', 'like', "%{$term}%"));
                });
            }
        });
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

        $homeIds = $this->teamIdentityIds($this->homeTeam);
        $awayIds = $this->teamIdentityIds($this->awayTeam);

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
     * Form entries from matches played before this fixture kicked off.
     *
     * A settled fixture's own result must never leak into the form it was
     * predicted from, and duplicate team records may point an entry at this
     * very match.
     *
     * @return Collection<int, TeamForm>
     */
    public function recentFormFor(Team $team, int $limit = 5): Collection
    {
        $teamIds = $this->teamIdentityIds($team);

        $form = TeamForm::query()
            ->whereIn('team_id', $teamIds)
            ->where(fn (Builder $query) => $query
                ->whereNull('fixture_id')
                ->orWhere('fixture_id', '!=', $this->id))
            ->where('played_at', '<', $this->kickoff_at)
            ->latest('played_at')
            ->limit($limit)
            ->get();

        if ($form->count() >= $limit) {
            return $form;
        }

        // `team_form` is only backfilled for competitions that were synced
        // with form recording enabled. The completed fixtures are the source
        // of truth, so fill the gap rather than showing an empty run of form.
        $knownFixtures = $form->pluck('fixture_id')->filter()->all();

        $derived = static::query()
            ->whereKeyNot($this->id)
            ->where('status', FixtureStatus::Finished->value)
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '<', $this->kickoff_at)
            ->where(fn (Builder $query) => $query
                ->whereIn('home_team_id', $teamIds)
                ->orWhereIn('away_team_id', $teamIds))
            ->latest('kickoff_at')
            ->limit($limit * 3)
            ->get()
            ->reject(fn (self $match): bool => in_array($match->id, $knownFixtures, true))
            ->map(function (self $match) use ($team, $teamIds): TeamForm {
                $isHome = $teamIds->contains($match->home_team_id);
                $goalsFor = $isHome ? (int) $match->home_score : (int) $match->away_score;
                $goalsAgainst = $isHome ? (int) $match->away_score : (int) $match->home_score;
                $result = $goalsFor > $goalsAgainst ? 'W' : ($goalsFor === $goalsAgainst ? 'D' : 'L');

                return new TeamForm([
                    'team_id' => $team->id,
                    'league_id' => $match->league_id,
                    'fixture_id' => $match->id,
                    'played_at' => $match->kickoff_at,
                    'is_home' => $isHome,
                    'result' => $result,
                    'goals_for' => $goalsFor,
                    'goals_against' => $goalsAgainst,
                    'points' => $result === 'W' ? 3 : ($result === 'D' ? 1 : 0),
                ]);
            });

        return $form
            ->concat($derived)
            ->sortByDesc(fn (TeamForm $entry): int => $entry->played_at?->getTimestamp() ?? 0)
            ->take($limit)
            ->values();
    }

    /**
     * The last finished match either club played before this fixture.
     */
    public function previousMatchFor(int $teamId): ?self
    {
        $team = Team::find($teamId);
        $teamIds = $team !== null ? $this->teamIdentityIds($team) : collect([$teamId]);

        return static::query()
            ->whereKeyNot($this->id)
            ->where('status', FixtureStatus::Finished->value)
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '<', $this->kickoff_at)
            ->where(fn (Builder $query) => $query
                ->whereIn('home_team_id', $teamIds)
                ->orWhereIn('away_team_id', $teamIds))
            ->with(['homeTeam', 'awayTeam'])
            ->latest('kickoff_at')
            ->first();
    }

    /**
     * Team ids whose names describe the same club in the same country.
     *
     * The feed importer occasionally creates a second record for a club
     * ("Getafe" and "Getafe" again after a re-sync). Historical lookups use
     * this map so a duplicate record still finds the club's previous match,
     * while same-named clubs from another country stay separate.
     *
     * @return Collection<int, int>
     */
    public function teamIdentityIds(Team $team): Collection
    {
        if (isset($this->teamIdentityCache[$team->id])) {
            return $this->teamIdentityCache[$team->id];
        }

        $sport = (string) ($this->sport ?: 'football');
        $fingerprint = Team::query()
            ->where('sport', $sport)
            ->selectRaw('COUNT(*) as team_count, MAX(updated_at) as latest_update')
            ->first();
        $token = (int) ($fingerprint->team_count ?? 0).'|'.(string) ($fingerprint->latest_update ?? '');

        if ((self::$teamIdentityFingerprints[$sport] ?? null) !== $token) {
            self::$teamIdentityFingerprints[$sport] = $token;
            self::$teamIdentityStatic[$sport] = [];
        }

        if (isset(self::$teamIdentityStatic[$sport][$team->id])) {
            return $this->teamIdentityCache[$team->id] = collect(self::$teamIdentityStatic[$sport][$team->id]);
        }

        $country = trim((string) $team->country);
        $key = TeamNameKey::for($team->name);

        $candidates = Team::query()
            ->where('sport', $sport)
            ->when($country !== '', fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner->where('country', $country)
                    ->orWhereNull('country')
                    ->orWhere('country', ''),
            ))
            ->get(['id', 'name'])
            ->filter(fn (Team $candidate): bool => $candidate->id === $team->id
                || TeamNameKey::matchesHistorical($candidate->name, $team->name));

        // A bare city name can describe more than one club ("Verona" is both
        // Hellas and Virtus, "Rangers" is several Scottish sides). When the
        // shorter name maps to multiple full names, only trust the exact
        // record so history is never borrowed from the wrong club.
        $extensions = $candidates
            ->map(fn (Team $candidate): string => TeamNameKey::for($candidate->name))
            ->reject(fn (string $candidateKey): bool => $candidateKey === $key)
            ->unique();

        if ($extensions->count() > 1) {
            $candidates = $candidates->filter(
                fn (Team $candidate): bool => TeamNameKey::for($candidate->name) === $key,
            );
        }

        $ids = $candidates
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        self::$teamIdentityStatic[$sport][$team->id] = $ids;

        return $this->teamIdentityCache[$team->id] = collect($ids);
    }

    /**
     * W/D/L from one team's point of view.
     */
    public function resultFor(int $teamId): ?string
    {
        if ($this->home_score === null || $this->away_score === null) {
            return null;
        }

        $isHome = $this->home_team_id === $teamId;

        if (! $isHome && $this->away_team_id !== $teamId) {
            // The previous match may point at a duplicate team record for the
            // same club, so resolve the side by identity rather than id.
            $team = Team::find($teamId);
            $teamIds = $team !== null ? $this->teamIdentityIds($team) : collect();

            $isHome = $teamIds->contains($this->home_team_id);

            if (! $isHome && ! $teamIds->contains($this->away_team_id)) {
                return null;
            }
        }

        $scored = $isHome ? (int) $this->home_score : (int) $this->away_score;
        $conceded = $isHome ? (int) $this->away_score : (int) $this->home_score;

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

    public function isWithinBookmakerListingWindow(): bool
    {
        return $this->kickoff_at !== null
            && $this->kickoff_at->lte(now()->addDays(BettingSlipService::BOOKMAKER_LISTING_WINDOW_DAYS));
    }

    public function topPrediction(): HasOne
    {
        return $this->hasOne(Prediction::class)
            ->ofMany(['probability' => 'max'], fn (Builder $query) => $query->where('is_recommended', true));
    }

    private const INSIGHTFUL_MARKETS = [
        'match_result', 'double_chance', 'btts',
        'over_under_1_5', 'over_under_2_5', 'over_under_3_5',
        'ht_result', 'htft',
    ];

    /**
     * Near-certain novelty lines that should not headline a fixture card.
     *
     * @var array<int, string>
     */
    private const NOVELTY_MARKETS = [
        'over_under_0_5',
        'correct_score',
        'htft',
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

    public static function isNoveltyMarket(?string $marketCode): bool
    {
        return in_array($marketCode, self::NOVELTY_MARKETS, true);
    }

    public function bestPrediction(): ?Prediction
    {
        $predictions = $this->relationLoaded('recommendedPredictions')
            ? $this->recommendedPredictions
            : $this->recommendedPredictions()->with('market')->get();

        $active = $predictions->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active ?? true);
        $eligible = $active->reject(
            fn (Prediction $prediction): bool => in_array($prediction->market?->code, self::NOVELTY_MARKETS, true)
        );
        $pool = $eligible->isNotEmpty() ? $eligible : $active;

        // The headline pick is simply the highest-probability model call.
        // Match-result/double-chance bonuses and extremity penalties used to
        // promote a 52% Away Win ahead of an 87% Over 1.5 Goals selection.
        return $pool
            ->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability)
            ->first();
    }

    public function predictionScore(): float
    {
        $prediction = $this->bestPrediction();

        return $prediction ? $this->predictionWeight($prediction) : 0.0;
    }

    private function predictionWeight(Prediction $prediction): float
    {
        return (float) $prediction->probability;
    }
}
