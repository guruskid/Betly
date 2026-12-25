<?php

namespace App\Http\Controllers;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\LeagueStanding;
use App\Models\Prediction;
use App\Models\PredictionAnalysis;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Services\Billing\PlanAccessService;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\Prediction\KeystoneService;
use App\Services\Prediction\LeagueTableResolver;
use App\Services\Prediction\PredictionAnalysisService;
use App\Services\Prediction\PredictionQualityService;
use App\Support\SportCatalog;
use App\Support\SportFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PredictionController extends Controller
{
    public function index(
        Request $request,
        PredictionQualityService $qualityService,
        PlanAccessService $access,
        KeystoneService $keystone,
    ): View {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'league' => ['nullable', 'integer'],
            'date' => ['nullable', 'string', 'max:30'],
            'market' => ['nullable', 'string', 'max:50'],
            'confidence' => ['nullable', 'in:high,medium,low'],
            'custom_date' => ['nullable', 'date'],
            'sport' => ['nullable', 'string', 'max:30'],
        ]);

        $activeSport = SportCatalog::resolve($filters['sport'] ?? null);
        $filters['sport'] = $activeSport;

        $buildQuery = function (bool $demo) use ($filters, $activeSport, $request): Builder {
            $query = Fixture::query()
                ->openForPredictions()
                ->forSport($activeSport)
                ->when($demo, fn (Builder $query) => $query->demo(), fn (Builder $query) => $query->real())
                // A fixture without reliable model data has nothing to publish on
                // the board; keep it reachable only by direct fixture URL.
                ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData())
                ->withExists('predictions')
                ->withExists(['analysis as has_analysis' => fn ($analysis) => $analysis
                    ->where('status', PredictionAnalysis::STATUS_COMPLETED)
                    ->whereNotNull('payload')])
                ->with([
                    'league',
                    'homeTeam',
                    'awayTeam',
                    'statistics',
                    'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
                ]);

            if (! empty($filters['q'])) {
                $search = $filters['q'];
                $query->where(function ($inner) use ($search): void {
                    $inner->whereHas('homeTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('awayTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('league', fn ($league) => $league->where('name', 'like', "%{$search}%"));
                });
            }

            if (! empty($filters['league'])) {
                $query->where('league_id', $filters['league']);
            }

            $this->applyDateFilter($query, $filters['date'] ?? null, $filters['custom_date'] ?? null);

            if (! empty($filters['market'])) {
                $marketCode = $filters['market'];
                $query->whereHas('predictions', function ($prediction) use ($marketCode): void {
                    $prediction->where('is_recommended', true)
                        ->whereHas('market', fn ($market) => $market->where('code', $marketCode));
                });

                // Every fixture carries every market, so filtering alone left the
                // board looking identical. Rank by the chosen market's probability
                // so the strongest calls for that market surface first.
                $query->orderByDesc(
                    Prediction::query()
                        ->select('probability')
                        ->whereColumn('predictions.fixture_id', 'fixtures.id')
                        ->where('is_recommended', true)
                        ->whereIn(
                            'prediction_market_id',
                            PredictionMarket::query()->select('id')->where('code', $marketCode),
                        )
                        ->limit(1),
                );
            }

            if (! empty($filters['confidence'])) {
                $confidence = $filters['confidence'];
                $query->whereHas('predictions', function ($prediction) use ($confidence): void {
                    $prediction->where('is_recommended', true)->where('confidence', $confidence);
                });
            }

            $this->applyFollowedPriority($query, $request);

            return $query;
        };

        $query = $buildQuery(false);
        $sampleFallback = false;

        if (! (clone $query)->exists()) {
            $demoQuery = $buildQuery(true);

            if ((clone $demoQuery)->exists()) {
                $query = $demoQuery;
                $sampleFallback = true;
            }
        }

        $fixtures = $query->orderBy('kickoff_at')->paginate(20)->withQueryString();

        if ($fixtures->currentPage() > 1 && $fixtures->isEmpty()) {
            abort(404);
        }

        $user = $request->user();
        $marketFilter = $filters['market'] ?? null;
        $selectedMarket = $marketFilter ? PredictionMarket::where('code', $marketFilter)->first() : null;

        $fixtures->getCollection()->each(function (Fixture $fixture) use ($access, $user): void {
            $allRecommended = $fixture->recommendedPredictions;
            $accessible = $access->accessiblePredictions($allRecommended, $user);
            $fixture->setAttribute('has_premium_pick', $allRecommended->isNotEmpty() && $accessible->isEmpty());
            $fixture->setRelation('recommendedPredictions', $accessible);
        });

        $markets = PredictionMarket::active()
            ->whereHas('predictions', fn (Builder $prediction) => $prediction->where('is_recommended', true))
            ->when(! $access->hasPremium($user), fn ($query) => $query->whereIn('code', config('plans.free_markets', [])))
            ->get();

        // Keeps the control honest when the URL names a market the visitor's
        // plan does not list, otherwise it reads "All markets" while the board
        // is filtered.
        if ($selectedMarket && ! $markets->contains('id', $selectedMarket->id)) {
            $markets->prepend($selectedMarket);
        }

        return view('predictions.index', [
            'fixtures' => $fixtures,
            'robots' => $fixtures->isEmpty() ? 'noindex, follow' : 'index, follow',
            'qualityByFixture' => $qualityService->forFixtures($fixtures->getCollection()),
            'leagues' => League::filterOptions(
                fn (Builder $query) => $query
                    ->openForPredictions()
                    ->forSport($activeSport)
                    ->when($sampleFallback, fn (Builder $query) => $query->demo(), fn (Builder $query) => $query->real())
                    ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData()),
                $activeSport,
            ),
            'markets' => $markets,
            'filters' => $filters,
            'sampleFallback' => $sampleFallback,
            'activeSport' => $activeSport,
            'marketFilter' => $marketFilter,
            'marketFilterName' => $selectedMarket?->name,
            'keystone' => $keystone->board($user),
            'slipIds' => collect((array) session('builder.selections', []))
                ->map(fn ($id): int => (int) $id)
                ->all(),
        ]);
    }

    /**
     * Dedicated scoreboard for matches that have already kicked off. Started
     * games are removed from the prediction table, so this is where visitors
     * can still find and search them.
     */
    public function live(Request $request, PlanAccessService $access): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'league' => ['nullable', 'integer'],
        ]);

        $feedBase = fn (): Builder => Fixture::query()
            ->liveNow()
            ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData());
        $realSports = SportFeed::realSports($feedBase());
        $demoSports = array_values(array_diff(SportCatalog::keys(), $realSports));

        $query = SportFeed::constrain(
            $feedBase()->with([
                'league',
                'homeTeam',
                'awayTeam',
                'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
            ]),
            $realSports,
            $demoSports,
        );

        if (! empty($filters['q'])) {
            $search = $filters['q'];
            $query->where(function ($inner) use ($search): void {
                $inner->whereHas('homeTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('awayTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('league', fn ($league) => $league->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['league'])) {
            $query->where('league_id', $filters['league']);
        }

        $summary = (clone $query)->toBase()->selectRaw(
            'count(*) as matches, '
            .'coalesce(sum(coalesce(home_score, 0) + coalesce(away_score, 0)), 0) as goals, '
            .'count(distinct league_id) as leagues, '
            .'sum(case when status = ? then 1 else 0 end) as halftime',
            [FixtureStatus::Halftime->value],
        )->first();

        $fixtures = $query->orderBy('kickoff_at')->paginate(30)->withQueryString();
        $user = $request->user();

        $fixtures->getCollection()->each(function (Fixture $fixture) use ($access, $user): void {
            $allRecommended = $fixture->recommendedPredictions;
            $accessible = $access->accessiblePredictions($allRecommended, $user);
            $fixture->setAttribute('has_premium_pick', $allRecommended->isNotEmpty() && $accessible->isEmpty());
            $fixture->setRelation('recommendedPredictions', $accessible);
        });

        return view('live.index', [
            'fixtures' => $fixtures,
            'summary' => $summary,
            'leagues' => League::filterOptions(fn (Builder $query) => SportFeed::constrain(
                $query
                    ->liveNow()
                    ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData()),
                $realSports,
                $demoSports,
            )),
            'filters' => $filters,
        ]);
    }

    public function show(
        Fixture $fixture,
        PredictionQualityService $qualityService,
        PlanAccessService $access,
        PredictionAnalysisService $analysisService,
        LeagueTableResolver $leagueTable,
    ): View {
        $fixture->load([
            'league',
            'homeTeam',
            'awayTeam',
            'statistics.team',
            'predictions' => fn ($query) => $query->with('market', 'result')->orderByDesc('probability'),
        ]);

        $user = request()->user();
        $fixture->loadMissing(['predictions.market', 'recommendedPredictions.market']);
        $bookableMarketCodes = app(BookmakerManager::class)->directlyBookableMarketCodes();

        // The engine reports the sample quality behind each output. A score
        // below the floor means it only saw league base rates, so the result
        // must not be presented as a model call even though we keep the
        // probabilities for internal review.
        $accessiblePredictions = $access->accessiblePredictions($fixture->predictions, $user);
        $reliablePredictions = $accessiblePredictions
            ->filter(fn (Prediction $prediction): bool => $prediction->hasReliableData())
            ->values();
        $insufficientData = $accessiblePredictions->isNotEmpty() && $reliablePredictions->isEmpty();

        $fixture->setRelation('predictions', $reliablePredictions);
        $fixture->setRelation(
            'recommendedPredictions',
            $access->accessiblePredictions($fixture->recommendedPredictions, $user)
                ->filter(fn (Prediction $prediction): bool => $prediction->hasReliableData()
                    && $prediction->isDirectlyBookable($fixture))
                ->values(),
        );

        $isIndexable = in_array($fixture->status, [FixtureStatus::Scheduled, FixtureStatus::Live, FixtureStatus::Halftime], true)
            && $reliablePredictions->isNotEmpty();
        $robots = $isIndexable ? 'index, follow' : 'noindex, follow';

        $predictionsByMarket = $reliablePredictions
            ->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active)
            ->groupBy('prediction_market_id')
            ->sortBy(fn (Collection $group) => $group->first()->market->sort_order);

        $bestPrediction = $access->bestAccessiblePrediction($fixture, $user);

        if ($bestPrediction !== null && ! $bestPrediction->isDirectlyBookable($fixture)) {
            $bestPrediction = $fixture->recommendedPredictions
                ->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability)
                ->first();
        }

        $valuePredictions = $reliablePredictions
            ->filter(fn (Prediction $prediction): bool => $prediction->value_edge !== null && (float) $prediction->value_edge > 0)
            ->sortByDesc('value_edge')
            ->take(3);

        $homeForm = $fixture->recentFormFor($fixture->homeTeam);
        $awayForm = $fixture->recentFormFor($fixture->awayTeam);

        $headToHead = $fixture->headToHeadMatches(5);

        // Each club's most recent completed match, shown under the head-to-head.
        $previousMatches = [
            'home' => $fixture->previousMatchFor($fixture->home_team_id),
            'away' => $fixture->previousMatchFor($fixture->away_team_id),
        ];

        $standings = LeagueStanding::query()
            ->where('league_id', $fixture->league_id)
            ->whereIn('team_id', [$fixture->home_team_id, $fixture->away_team_id])
            ->get()
            ->keyBy('team_id');

        if ($standings->isEmpty()) {
            $standings = $leagueTable->positions($fixture->league, $fixture->kickoff_at, $fixture->season);
        }

        $analysis = $analysisService->forFixture($fixture);

        return view('predictions.show', [
            'fixture' => $fixture,
            'robots' => $robots,
            'predictionsByMarket' => $predictionsByMarket,
            'bestPrediction' => $bestPrediction,
            'valuePredictions' => $valuePredictions,
            'homeForm' => $homeForm,
            'awayForm' => $awayForm,
            'headToHead' => $headToHead,
            'previousMatches' => $previousMatches,
            'standings' => $standings,
            'chartData' => $this->chartData($predictionsByMarket),
            'dataMode' => SystemSetting::get('football.data_mode', 'demo'),
            'quality' => $qualityService->forFixture($fixture),
            'insufficientData' => $insufficientData,
            'analysis' => $analysis,
            'analysisPending' => $analysis === null && $analysisService->isPending($fixture),
            'isWatched' => request()->user()?->watchedFixtures()->whereKey($fixture->id)->exists() ?? false,
            'bookableMarketCodes' => $bookableMarketCodes,
        ]);
    }

    private function applyFollowedPriority($query, Request $request): void
    {
        $user = $request->user();

        if (! $user) {
            return;
        }

        $teamIds = $user->followedTeams()->pluck('teams.id');
        $leagueIds = $user->followedLeagues()->pluck('leagues.id');

        if ($teamIds->isEmpty() && $leagueIds->isEmpty()) {
            return;
        }

        $conditions = [];
        $bindings = [];

        if ($teamIds->isNotEmpty()) {
            $placeholders = $teamIds->map(fn (): string => '?')->implode(',');
            $conditions[] = "home_team_id IN ({$placeholders})";
            $conditions[] = "away_team_id IN ({$placeholders})";
            $bindings = [...$bindings, ...$teamIds->all(), ...$teamIds->all()];
        }

        if ($leagueIds->isNotEmpty()) {
            $conditions[] = 'league_id IN ('.$leagueIds->map(fn (): string => '?')->implode(',').')';
            $bindings = [...$bindings, ...$leagueIds->all()];
        }

        $query->orderByRaw('CASE WHEN '.implode(' OR ', $conditions).' THEN 0 ELSE 1 END', $bindings);
    }

    private function applyDateFilter($query, ?string $date, ?string $customDate): void
    {
        match ($date) {
            'today' => $query->whereBetween('kickoff_at', [Carbon::today()->startOfDay(), Carbon::today()->endOfDay()]),
            'tomorrow' => $query->whereBetween('kickoff_at', [Carbon::tomorrow()->startOfDay(), Carbon::tomorrow()->endOfDay()]),
            'weekend' => $query->whereBetween('kickoff_at', [
                Carbon::now()->next(Carbon::SATURDAY)->startOfDay(),
                Carbon::now()->next(Carbon::SUNDAY)->endOfDay(),
            ]),
            'custom' => $customDate
                ? $query->whereBetween('kickoff_at', [Carbon::parse($customDate)->startOfDay(), Carbon::parse($customDate)->endOfDay()])
                : null,
            default => null,
        };
    }

    /**
     * @param  Collection<int, Collection<int, Prediction>>  $predictionsByMarket
     * @return array<string, mixed>
     */
    private function chartData(Collection $predictionsByMarket): array
    {
        $result = $predictionsByMarket->first(fn (Collection $group) => $group->first()->market->code === 'match_result');
        $goals = $predictionsByMarket->first(fn (Collection $group) => $group->first()->market->code === 'over_under_2_5');
        $btts = $predictionsByMarket->first(fn (Collection $group) => $group->first()->market->code === 'btts');
        $scores = $predictionsByMarket->first(fn (Collection $group) => $group->first()->market->code === 'correct_score');

        return [
            'result' => $result ? [
                'labels' => $result->pluck('outcome_label')->values(),
                'values' => $result->pluck('probability')->map(fn ($value): float => (float) $value)->values(),
            ] : null,
            'goals' => $goals ? [
                'labels' => $goals->pluck('outcome_label')->values(),
                'values' => $goals->pluck('probability')->map(fn ($value): float => (float) $value)->values(),
            ] : null,
            'btts' => $btts ? [
                'labels' => $btts->pluck('outcome_label')->values(),
                'values' => $btts->pluck('probability')->map(fn ($value): float => (float) $value)->values(),
            ] : null,
            'scores' => $scores ? [
                'labels' => $scores->pluck('outcome_label')->values(),
                'values' => $scores->pluck('probability')->map(fn ($value): float => (float) $value)->values(),
            ] : null,
        ];
    }
}
