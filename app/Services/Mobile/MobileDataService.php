<?php

namespace App\Services\Mobile;

use App\Enums\PredictionStatus;
use App\Models\Announcement;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionAnalysis;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Models\Team;
use App\Models\TeamForm;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\Football\TeamNameMatcher;
use App\Services\Prediction\PredictionAnalysisService;
use App\Support\SportCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MobileDataService
{
    /** @var array<string, bool> */
    private array $marketAccess = [];

    /** @var array<int, string>|null */
    private ?array $bookableMarketCodes = null;

    public function __construct(
        private readonly PlanAccessService $access,
        private readonly PredictionAnalysisService $analysis,
        private readonly BookmakerManager $bookmakers,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fixtures(?User $user, ?int $limit = null): array
    {
        $limit = max(1, min($limit ?? (int) config('mobile.fixture_limit', 50), 100));
        $fixtures = collect();

        foreach (SportCatalog::keys() as $sport) {
            // The prediction feed only carries matches that have not kicked
            // off. Started or stale scheduled rows used to fill the limit and
            // leave the app with nothing it could add to a slip. Live matches
            // are delivered separately by liveFixtures().
            $rows = $this->feedQuery($sport)
                ->openForPredictions()
                ->real()
                ->orderBy('kickoff_at')
                ->limit($limit)
                ->get();

            if ($rows->isEmpty()) {
                $rows = $this->feedQuery($sport)
                    ->openForPredictions()
                    ->demo()
                    ->orderBy('kickoff_at')
                    ->limit($limit)
                    ->get();
            }

            $fixtures = $fixtures->merge($rows);
        }

        return $fixtures
            ->sortBy('kickoff_at')
            ->take($limit)
            ->values()
            ->map(fn (Fixture $fixture): array => $this->fixture($fixture, $user))
            ->all();
    }

    /**
     * Matches in play only, for the mobile live scoreboard.
     *
     * @return array<int, array<string, mixed>>
     */
    public function liveFixtures(?User $user, ?int $limit = null): array
    {
        $limit = max(1, min($limit ?? (int) config('mobile.live_fixture_limit', 120), 200));
        $fixtures = collect();

        foreach (SportCatalog::keys() as $sport) {
            $rows = $this->feedQuery($sport)
                ->liveNow()
                ->real()
                ->orderBy('kickoff_at')
                ->limit($limit)
                ->get();

            if ($rows->isEmpty()) {
                $rows = $this->feedQuery($sport)
                    ->liveNow()
                    ->demo()
                    ->orderBy('kickoff_at')
                    ->limit($limit)
                    ->get();
            }

            $fixtures = $fixtures->merge($rows);
        }

        return $fixtures
            ->sortBy('kickoff_at')
            ->take($limit)
            ->values()
            ->map(fn (Fixture $fixture): array => $this->fixture($fixture, $user))
            ->all();
    }

    private function feedQuery(string $sport, bool $requirePredictions = true): Builder
    {
        return Fixture::query()
            ->where('sport', $sport)
            ->when($requirePredictions, fn (Builder $query) => $query
                ->whereHas('predictions', fn ($predictions) => $predictions->recommended()->reliableData()))
            ->withExists(['analysis as has_analysis' => fn ($analysis) => $analysis
                ->where('status', PredictionAnalysis::STATUS_COMPLETED)
                ->whereNotNull('payload')])
            ->with([
                'league',
                'homeTeam',
                'awayTeam',
                'homeTeam.form' => fn ($query) => $query->latest('played_at')->limit(8),
                'awayTeam.form' => fn ($query) => $query->latest('played_at')->limit(8),
                'predictions.market',
                'predictions.result',
                // `bestPrediction()` reads this relation; without it every
                // fixture in the feed fired its own predictions query.
                'recommendedPredictions.market',
            ]);
    }

    /**
     * Every active competition that has upcoming real fixtures, so the mobile
     * filters do not depend on the limited bootstrap fixture page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function leagues(): array
    {
        return League::query()
            ->active()
            ->whereIn('sport', SportCatalog::keys())
            ->withCount(['fixtures as matches_count' => function (Builder $query): void {
                $query->openForPredictions();
            }])
            ->get(['id', 'name', 'short_name', 'country', 'sport', 'logo_url', 'priority'])
            ->unique(fn (League $league): string => mb_strtolower(trim($league->name)).'|'.mb_strtolower(trim((string) $league->country)))
            ->values()
            ->map(fn (League $league): array => [
                'id' => $league->id,
                'name' => $league->name,
                'short_name' => $league->short_name,
                'country' => $league->country,
                'sport' => $league->sport ?: 'football',
                'logo_url' => $this->assetUrl($league->logo_url),
                'matches_count' => (int) $league->matches_count,
            ])
            ->all();
    }

    /**
     * All active prediction markets for the mobile market filter, including
     * the over/under line markets.
     *
     * @return array<int, array<string, mixed>>
     */
    public function markets(): array
    {
        $bookable = $this->directlyBookableMarketCodes();

        return PredictionMarket::query()
            ->active()
            ->when($bookable !== [], fn (Builder $query) => $query->whereIn('code', $bookable))
            ->get(['code', 'name', 'category'])
            ->map(fn (PredictionMarket $market): array => [
                'code' => $market->code,
                'name' => $market->name,
                'category' => $market->category,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function fixture(Fixture $fixture, ?User $user, bool $withHeadToHead = false, bool $withPredictions = true): array
    {
        $fixture->loadMissing([
            'league',
            'homeTeam',
            'awayTeam',
            'predictions.market',
            'predictions.result',
            'recommendedPredictions.market',
        ]);

        $visiblePredictions = $fixture->predictions
            ->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active === true
                && $prediction->hasReliableData()
                && $this->canAccessMarket($prediction, $user))
            ->sortByDesc('probability')
            ->values();

        $bookmakerMap = $visiblePredictions
            ->mapWithKeys(fn (Prediction $prediction): array => [
                $prediction->id => $this->bookmakers->enabled()->isEmpty()
                    ? []
                    : $this->bookmakers->directBookmakersForSelection(
                        $fixture,
                        (string) ($prediction->market?->code ?? ''),
                        $prediction->outcome_code,
                        $prediction->line,
                    ),
            ]);
        $bookableMap = $bookmakerMap
            ->map(fn (array $bookmakers): bool => $bookmakers !== []);

        $visiblePredictions = $visiblePredictions
            ->filter(fn (Prediction $prediction): bool => (bool) ($bookableMap[$prediction->id] ?? false))
            ->values();

        $bookablePredictions = $visiblePredictions;

        // The served recommendation always follows the model favourite for
        // each directly bookable market, even if a legacy row still carries an
        // old value-gate flag. The client applies the same rule to cached
        // snapshots. Unbookable markets stay visible as analysis only but can
        // never become a headline pick or checkout suggestion.
        $recommendedByMarket = $bookablePredictions
            ->groupBy('prediction_market_id')
            ->map(fn (Collection $group): int => (int) $group->sortByDesc('probability')->first()->id);

        $best = $fixture->bestPrediction();
        if ($best === null
            || ! $visiblePredictions->contains(fn (Prediction $prediction): bool => $prediction->id === $best->id)
            || ($recommendedByMarket[$best->prediction_market_id] ?? null) !== $best->id) {
            $best = $visiblePredictions
                ->first(fn (Prediction $prediction): bool => ($recommendedByMarket[$prediction->prediction_market_id] ?? null) === $prediction->id);
        }

        $analysisPayload = $withHeadToHead
            ? $this->analysis->forFixture($fixture)?->toApiPayload()
            : null;

        return [
            'id' => $fixture->id,
            'sport' => $fixture->sport ?: ($fixture->league->sport ?? 'football'),
            'league' => [
                'id' => $fixture->league->id,
                'name' => $fixture->league->name,
                'short_name' => $fixture->league->short_name,
                'country' => $fixture->league->country,
                'sport' => $fixture->league->sport ?: 'football',
                'logo_url' => $this->assetUrl($fixture->league->logo_url),
            ],
            'home_team' => [
                'name' => $fixture->homeTeam->name,
                'short_name' => $fixture->homeTeam->short_name,
                'logo_url' => $this->assetUrl($fixture->homeTeam->logo_url),
                'form' => $this->teamForm($this->formFor($fixture, $fixture->homeTeam, $withHeadToHead)),
            ],
            'away_team' => [
                'name' => $fixture->awayTeam->name,
                'short_name' => $fixture->awayTeam->short_name,
                'logo_url' => $this->assetUrl($fixture->awayTeam->logo_url),
                'form' => $this->teamForm($this->formFor($fixture, $fixture->awayTeam, $withHeadToHead)),
            ],
            'kickoff_at' => $fixture->kickoff_at->toIso8601String(),
            'status' => $fixture->status->value,
            'status_label' => $fixture->status->label(),
            'minute' => $fixture->minute,
            'venue' => $fixture->venue,
            'round' => $fixture->round,
            'scores' => [
                'home' => $fixture->home_score,
                'away' => $fixture->away_score,
                'halftime_home' => $fixture->ht_home_score,
                'halftime_away' => $fixture->ht_away_score,
            ],
            'head_to_head' => $withHeadToHead
                ? $fixture->headToHeadMatches(8)->map(fn (Fixture $meeting): array => [
                    'id' => $meeting->id,
                    'kickoff_at' => $meeting->kickoff_at->toIso8601String(),
                    'home_team' => $meeting->homeTeam->name,
                    'away_team' => $meeting->awayTeam->name,
                    'home_score' => $meeting->home_score,
                    'away_score' => $meeting->away_score,
                    'home_is_current_home' => $meeting->home_team_id === $fixture->home_team_id
                        || TeamNameMatcher::matches($meeting->homeTeam->name, $fixture->homeTeam->name),
                ])->all()
                : [],
            'previous_matches' => $withHeadToHead
                ? [
                    'home' => $this->previousMatchPayload($fixture->previousMatchFor($fixture->home_team_id), $fixture->home_team_id),
                    'away' => $this->previousMatchPayload($fixture->previousMatchFor($fixture->away_team_id), $fixture->away_team_id),
                ]
                : null,
            'predictions' => $withPredictions
                ? $visiblePredictions
                    ->map(fn (Prediction $prediction): array => array_merge(
                        $this->prediction($prediction),
                        [
                            'recommended' => ($recommendedByMarket[$prediction->prediction_market_id] ?? null) === $prediction->id,
                            'is_best' => $best !== null && $prediction->id === $best->id,
                            'direct_bookable' => (bool) ($bookableMap[$prediction->id] ?? false),
                            'bookmakers' => $bookmakerMap[$prediction->id] ?? [],
                        ],
                    ))
                    ->all()
                : [],
            // The Qwen review is only attached to the detail payload; list
            // endpoints carry a lightweight flag so cards can show the AI badge.
            'has_analysis' => $analysisPayload !== null
                || (bool) ($fixture->getAttribute('has_analysis') ?? false),
            'analysis' => $analysisPayload,
        ];
    }

    /**
     * Market codes at least one enabled bookmaker can turn into a direct
     * booking code. Empty means no bookmaker integrations are enabled, so
     * callers should not filter (offline/demo analysis).
     *
     * @return array<int, string>
     */
    private function directlyBookableMarketCodes(): array
    {
        if ($this->bookableMarketCodes !== null) {
            return $this->bookableMarketCodes;
        }

        return $this->bookableMarketCodes = $this->bookmakers->directlyBookableMarketCodes();
    }

    private function canBookDirectlyForFixture(Fixture $fixture, Prediction $prediction): bool
    {
        $marketCode = $prediction->market?->code;

        if ($marketCode === null || $marketCode === '') {
            return false;
        }

        if ($this->bookmakers->enabled()->isEmpty()) {
            return true;
        }

        return $this->bookmakers->supportsDirectSelection(
            $fixture,
            $marketCode,
            $prediction->outcome_code,
            $prediction->line,
        );
    }

    private function canBookDirectly(?string $marketCode): bool
    {
        if ($marketCode === null || $marketCode === '') {
            return false;
        }

        $bookable = $this->directlyBookableMarketCodes();

        if ($bookable === []) {
            return true;
        }

        return in_array($marketCode, $bookable, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previousMatchPayload(?Fixture $match, int $teamId): ?array
    {
        if (! $match) {
            return null;
        }

        return [
            'kickoff_at' => $match->kickoff_at?->toIso8601String(),
            'home_team' => $match->homeTeam?->short_name ?: $match->homeTeam?->name,
            'away_team' => $match->awayTeam?->short_name ?: $match->awayTeam?->name,
            'home_score' => $match->home_score,
            'away_score' => $match->away_score,
            'result' => $match->resultFor($teamId),
        ];
    }

    /**
     * Build the analyzer's "model's pick for each game" list for mobile.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function analyzerSuggestions(array $rows, ?User $user, bool $fullAccess = false): array
    {
        $fixtureIds = collect($rows)
            ->pluck('fixture_id')
            ->filter()
            ->unique()
            ->values();

        if ($fixtureIds->isEmpty()) {
            return [];
        }

        $allowedMarkets = [
            'match_result',
            'double_chance',
            'draw_no_bet',
            'btts',
            'over_under_1_5',
            'over_under_2_5',
            'over_under_3_5',
        ];

        $predictions = Prediction::query()
            ->whereIn('fixture_id', $fixtureIds)
            ->whereHas('market', fn ($query) => $query
                ->whereIn('code', $allowedMarkets)
                ->where('is_active', true))
            ->with(['market', 'fixture.homeTeam', 'fixture.awayTeam', 'fixture.league'])
            ->get()
            ->groupBy('fixture_id');

        $suggestions = [];
        $seen = [];

        foreach ($rows as $row) {
            $fixtureId = $row['fixture_id'] ?? null;

            if ($fixtureId === null || isset($seen[$fixtureId])) {
                continue;
            }

            $seen[$fixtureId] = true;
            $group = $predictions->get($fixtureId);

            if (! $group || $group->isEmpty()) {
                continue;
            }

            /** @var Prediction $best */
            $best = $group->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability)->first();

            if (! $best->fixture || (! $fullAccess && ! $this->canAccess($best, $user))) {
                continue;
            }

            $currentProbability = isset($row['probability']) && is_numeric($row['probability'])
                ? (float) $row['probability']
                : null;

            $suggestions[] = [
                'fixture' => $this->fixture($best->fixture, $user),
                'prediction' => $this->prediction($best),
                'prediction_id' => $best->id,
                'fixture_id' => $best->fixture_id,
                'market_code' => $best->market->code,
                'market_name' => $best->market->name,
                'outcome_label' => $best->outcome_label,
                'probability' => round((float) $best->probability, 1),
                'fair_odds' => $best->fairOdds(),
                'current_probability' => $currentProbability !== null ? round($currentProbability, 1) : null,
                'is_current' => $row['market_code'] === $best->market->code
                    && ($row['outcome_code'] ?? null) === $best->outcome_code,
                'can_add' => $best->fixture->isPredictionOpen(),
            ];
        }

        usort($suggestions, function (array $a, array $b): int {
            if ($a['is_current'] !== $b['is_current']) {
                return $a['is_current'] ? 1 : -1;
            }

            return $b['probability'] <=> $a['probability'];
        });

        return $suggestions;
    }

    /**
     * @return array<string, mixed>
     */
    public function prediction(Prediction $prediction): array
    {
        $prediction->loadMissing('market');

        return [
            'id' => $prediction->id,
            'fixture_id' => $prediction->fixture_id,
            'market_code' => $prediction->market->code,
            'market_name' => $prediction->market->name,
            'market_description' => (string) ($prediction->market->description ?? ''),
            'category' => $prediction->market->category,
            'outcome_label' => $prediction->outcome_label,
            'probability' => (float) $prediction->probability,
            'confidence' => $prediction->confidence->value,
            'recommended' => $prediction->is_recommended,
            'explanation' => $prediction->explanation,
            'odds' => $prediction->odds !== null ? (float) $prediction->odds : null,
            'implied_probability' => $prediction->implied_probability !== null
                ? (float) $prediction->implied_probability
                : null,
            'value_edge' => $prediction->value_edge !== null
                ? (float) $prediction->value_edge
                : null,
            'result_status' => $prediction->result?->status?->value,
            'actual_outcome' => $prediction->result?->actual_outcome,
            'model_version' => $prediction->model_version,
            'generated_at' => $prediction->generated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function history(?User $user, ?int $limit = null): array
    {
        $limit = $limit ?? (int) config('mobile.history_limit', 100);

        $query = PredictionHistory::query()
            ->with('prediction.market')
            ->whereIn('sport', SportCatalog::keys())
            ->where('is_backtest', false)
            ->whereIn('status', ['won', 'lost', 'void'])
            ->where('kickoff_at', '<=', now())
            ->latest('kickoff_at')
            ->limit(max(1, min($limit, 1000)));

        if (! $this->access->hasPremium($user)) {
            $freeMarkets = config('plans.free_markets', []);
            $freeMarketNames = config('plans.free_market_names', []);
            $query->where(function ($query) use ($freeMarkets, $freeMarketNames): void {
                $query->whereIn('snapshot->market_code', $freeMarkets)
                    ->orWhereIn('market_name', $freeMarketNames)
                    ->orWhereHas(
                        'prediction.market',
                        fn ($market) => $market->whereIn('code', $freeMarkets),
                    );
            });
            $query->whereNotExists(function ($sub) use ($freeMarkets, $freeMarketNames): void {
                $sub->selectRaw('1')
                    ->from('prediction_history as better')
                    ->whereColumn('better.fixture_id', 'prediction_history.fixture_id')
                    ->whereColumn('better.sport', 'prediction_history.sport')
                    ->where('better.is_backtest', false)
                    ->whereIn('better.status', ['won', 'lost', 'void'])
                    ->where(function ($market) use ($freeMarkets, $freeMarketNames): void {
                        $market->whereIn('better.snapshot->market_code', $freeMarkets)
                            ->orWhereIn('better.market_name', $freeMarketNames);
                    })
                    ->where(function ($higher): void {
                        $higher->whereColumn('better.probability', '>', 'prediction_history.probability')
                            ->orWhere(function ($tie): void {
                                $tie->whereColumn('better.probability', 'prediction_history.probability')
                                    ->whereColumn('better.id', '>', 'prediction_history.id');
                            });
                    });
            });
        } else {
            $query->where('is_primary', true);
        }

        return $query->get()
            ->filter(fn (PredictionHistory $history): bool => $this->canAccessHistory($history, $user))
            ->values()
            ->map(fn (PredictionHistory $history): array => $this->historyItem($history))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function historyItem(PredictionHistory $history): array
    {
        $score = $history->snapshot['score'] ?? [];
        $halfTime = $history->snapshot['half_time'] ?? [];

        return [
            'id' => $history->id,
            'fixture_id' => $history->fixture_id,
            'sport' => $history->sport ?: 'football',
            'fixture_label' => $history->fixture_label,
            'league_name' => $history->league_name,
            'market_name' => $history->market_name,
            'outcome_label' => $history->outcome_label,
            'probability' => (float) $history->probability,
            'confidence' => (string) $history->getRawOriginal('confidence'),
            'status' => $history->status->value,
            'actual_outcome' => $history->snapshot['actual_outcome'] ?? null,
            'score' => [
                'home' => $score['home'] ?? null,
                'away' => $score['away'] ?? null,
                'halftime_home' => $halfTime['home'] ?? null,
                'halftime_away' => $halfTime['away'] ?? null,
            ],
            'kickoff_at' => $history->kickoff_at->toIso8601String(),
            'settled_at' => $history->settled_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, int|float>
     */
    public function stats(): array
    {
        $base = fn () => PredictionHistory::query()->where('is_backtest', false);

        // Aggregated in SQL: hydrating every history row in PHP took seconds
        // on the mobile bootstrap call.
        $totals = $base()
            ->toBase()
            ->selectRaw(
                "sum(case when status in ('won','lost') then 1 else 0 end) as settled, "
                ."sum(case when status = 'won' then 1 else 0 end) as wins, "
                ."sum(case when status = 'pending' then 1 else 0 end) as pending, "
                .'avg(probability) as average_probability',
            )
            ->first();

        $settledCount = (int) ($totals->settled ?? 0);
        $wins = (int) ($totals->wins ?? 0);

        // The streak only needs the most recent verdicts, and the weekly
        // series only covers the last seven weeks.
        $recentStatuses = $base()
            ->whereIn('status', ['won', 'lost'])
            ->orderByDesc('settled_at')
            ->orderByDesc('id')
            ->limit(100)
            ->pluck('status');

        $streak = 0;

        foreach ($recentStatuses as $status) {
            // `pluck` runs the enum cast, so normalise before comparing.
            $value = $status instanceof PredictionStatus ? $status->value : (string) $status;

            if ($value !== 'won') {
                break;
            }

            $streak++;
        }

        $weekStart = now()->subWeeks(7)->startOfWeek();
        $weekly = $base()
            ->whereIn('status', ['won', 'lost'])
            ->whereNotNull('kickoff_at')
            ->whereBetween('kickoff_at', [$weekStart, now()->endOfWeek()])
            ->get(['kickoff_at', 'status'])
            ->groupBy(fn (PredictionHistory $history): string => $history->kickoff_at
                ? $history->kickoff_at->copy()->startOfWeek()->toDateString()
                : '');

        $weeklySeries = [];

        for ($weeksAgo = 7; $weeksAgo >= 1; $weeksAgo--) {
            $start = now()->subWeeks($weeksAgo)->startOfWeek();
            $week = $weekly->get($start->toDateString(), collect());
            $weekWins = $week->filter(
                fn (PredictionHistory $history): bool => $history->status->value === 'won',
            )->count();

            $weeklySeries[] = $week->isEmpty()
                ? 0.0
                : round(($weekWins / $week->count()) * 100, 1);
        }

        return [
            'accuracy' => $settledCount > 0 ? round(($wins / $settledCount) * 100, 1) : 0.0,
            'settled' => $settledCount,
            'pending' => (int) ($totals->pending ?? 0),
            'average_probability' => round((float) ($totals->average_probability ?? 0), 1),
            'current_streak' => $streak,
            'weekly_accuracy' => end($weeklySeries) ?: 0.0,
            'weekly_accuracy_series' => $weeklySeries,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function announcements(?User $user): array
    {
        return Announcement::query()
            ->active()
            ->forUser($user)
            ->latest()
            ->limit(3)
            ->get()
            ->map(fn (Announcement $announcement): array => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'message' => $announcement->message,
                'level' => $announcement->level,
                'action_label' => $announcement->action_label,
                'action_url' => $announcement->action_url,
            ])
            ->all();
    }

    /**
     * @return array{version: string, data_mode: string}
     */
    public function model(): array
    {
        $version = SystemSetting::get('ai.last_model_version');

        if (blank($version)) {
            $version = Prediction::query()->latest('generated_at')->value('model_version') ?? 'unavailable';
        }

        return [
            'version' => (string) $version,
            'data_mode' => (string) SystemSetting::get(
                'football.data_mode',
                config('football.active_key') ? 'live' : 'demo',
            ),
        ];
    }

    public function canAccess(Prediction $prediction, ?User $user): bool
    {
        return $this->canAccessMarket($prediction, $user);
    }

    /**
     * @return array<int, string>
     */
    /**
     * Use the preloaded team form for list responses. Deriving form from
     * historical fixtures per team made the mobile bootstrap run hundreds of
     * queries; detail screens still compute the fallback when needed.
     */
    private function formFor(Fixture $fixture, Team $team, bool $withDerived): Collection
    {
        if ($withDerived) {
            return $fixture->recentFormFor($team);
        }

        if (! $team->relationLoaded('form')) {
            return collect();
        }

        return $team->form
            ->filter(fn (TeamForm $form): bool => (int) $form->fixture_id !== (int) $fixture->id
                && $form->played_at !== null
                && $form->played_at->lt($fixture->kickoff_at))
            ->sortByDesc('played_at')
            ->take(5)
            ->values();
    }

    private function teamForm(Collection $forms): array
    {
        return $forms->sortByDesc('played_at')
            ->take(5)
            ->pluck('result')
            ->map(fn ($result): string => mb_strtoupper((string) $result))
            ->values()
            ->all();
    }

    private function canAccessMarket(Prediction $prediction, ?User $user): bool
    {
        $prediction->loadMissing('market');

        if (! $prediction->market) {
            return false;
        }

        $key = ($user?->id ?? 'guest').':'.$prediction->market->code;

        return $this->marketAccess[$key] ??= $this->access->canAccessMarket(
            $prediction->market->code,
            $user,
        );
    }

    private function assetUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return filter_var($path, FILTER_VALIDATE_URL) ? $path : url($path);
    }

    private function canAccessHistory(PredictionHistory $history, ?User $user): bool
    {
        $marketCode = data_get($history->snapshot, 'market_code')
            ?? $history->prediction?->market?->code;

        if (is_string($marketCode) && $marketCode !== '') {
            return $this->access->canAccessMarket($marketCode, $user);
        }

        if (in_array((string) $history->market_name, config('plans.free_market_names', []), true)) {
            return true;
        }

        return $this->access->hasPremium($user);
    }
}
