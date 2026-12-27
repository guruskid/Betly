<?php

namespace App\Http\Controllers;

use App\Models\BookmakerIntegration;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionAnalysis;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Bookmakers\BettingSlipService;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\Bookmakers\MarketAvailability;
use App\Services\Prediction\KeystoneService;
use App\Services\Prediction\PredictionAnalysisService;
use App\Services\Prediction\PredictionAnalyticsService;
use App\Support\SportCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(
        Request $request,
        PredictionAnalyticsService $analytics,
        PlanAccessService $access,
        KeystoneService $keystone,
        PredictionAnalysisService $analysisService,
    ): View {
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'league' => ['nullable', 'integer'],
            'date' => ['nullable', 'in:all,today,tomorrow,weekend'],
            'confidence' => ['nullable', 'in:high,medium,low'],
            'fixture' => ['nullable', 'integer'],
            'sport' => ['nullable', 'string', 'max:30'],
        ]);

        $activeSport = SportCatalog::resolve($filters['sport'] ?? null);
        $filters['sport'] = $activeSport;
        $dataMode = SystemSetting::get('football.data_mode', config('football.active_key') ? 'live' : 'demo');

        // The desk is a today-first view. When the request does not choose a
        // date, show today only if it has at least one publishable call;
        // otherwise use the next upcoming calls so the desk is not a wall of
        // "insufficient data" cards while tomorrow's fixtures are readable.
        if (($filters['date'] ?? null) === null) {
            $hasPublishableToday = Fixture::query()
                ->openForPredictions()
                ->forSport($activeSport)
                ->when($dataMode === 'demo', fn (Builder $query) => $query->demo(), fn (Builder $query) => $query->real())
                ->whereDate('kickoff_at', Carbon::today())
                ->when($dataMode !== 'demo', fn (Builder $query) => $query->whereHas(
                    'predictions',
                    fn (Builder $prediction) => $prediction->recommended()->reliableData(),
                ))
                ->exists();

            $filters['date'] = $hasPublishableToday ? 'today' : 'all';
        }

        $buildQuery = function (bool $demo) use ($filters, $activeSport) {
            $query = Fixture::query()
                ->openForPredictions()
                ->forSport($activeSport)
                ->when($demo, fn ($query) => $query->demo(), fn ($query) => $query->real())
                ->when(! $demo, fn ($query) => $query->whereHas(
                    'predictions',
                    fn (Builder $prediction) => $prediction->recommended()->reliableData(),
                ))
                ->with([
                    'league',
                    'homeTeam',
                    'awayTeam',
                    'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
                ]);

            $query->search($filters['q'] ?? null);

            if (! empty($filters['league'])) {
                $query->where('league_id', $filters['league']);
            }

            match ($filters['date'] ?? 'all') {
                'today' => $query->whereBetween('kickoff_at', [Carbon::today()->startOfDay(), Carbon::today()->endOfDay()]),
                'tomorrow' => $query->whereBetween('kickoff_at', [Carbon::tomorrow()->startOfDay(), Carbon::tomorrow()->endOfDay()]),
                'weekend' => $query->whereBetween('kickoff_at', [
                    Carbon::now()->next(Carbon::SATURDAY)->startOfDay(),
                    Carbon::now()->next(Carbon::SUNDAY)->endOfDay(),
                ]),
                default => null,
            };

            if (! empty($filters['confidence'])) {
                $confidence = $filters['confidence'];
                $query->whereHas('predictions', fn ($prediction) => $prediction->where('is_recommended', true)->where('confidence', $confidence));
            }

            return $query;
        };

        $useDemo = $dataMode === 'demo';
        $sampleFallback = false;
        $query = $buildQuery($useDemo);

        // Live data always wins. If the live provider has nothing for this view
        // (for example, no matches in the covered competitions today), fall
        // back to the labelled sample dataset instead of showing an empty desk.
        if (! $useDemo && ! (clone $query)->exists()) {
            $demoQuery = $buildQuery(true);

            if ((clone $demoQuery)->exists()) {
                $useDemo = true;
                $sampleFallback = true;
                $query = $demoQuery;
            }
        }

        // Rank fixtures by the same rule used for their headline pick: the
        // highest-probability recommended model call, ignoring novelty lines
        // such as Over 0.5 Goals. This keeps "strongest first" aligned with
        // the percentage shown on each card.
        //
        // The subquery scans every upcoming fixture, so only the ordered ids are
        // cached; prediction batches run every half hour, hence the short TTL.
        $cacheKey = 'home:d2:'.md5(json_encode($filters).'|'.($useDemo ? 'demo' : 'live'));
        $minimumQuality = (float) config('betly.minimum_data_quality', 0.25);
        $noveltyMarkets = ['over_under_0_5', 'correct_score', 'htft'];

        $loadIds = function () use ($query, $filters, $minimumQuality, $noveltyMarkets): array {
            $deskScore = Prediction::query()
                ->selectRaw('MAX(predictions.probability)')
                ->join('prediction_markets', 'prediction_markets.id', '=', 'predictions.prediction_market_id')
                ->whereColumn('predictions.fixture_id', 'fixtures.id')
                ->where('prediction_markets.is_active', true)
                ->whereNotIn('prediction_markets.code', $noveltyMarkets)
                ->where('predictions.is_recommended', true)
                ->when(Prediction::hasDataQualityColumn(), fn (Builder $inner) => $inner
                    ->where(function (Builder $quality) use ($minimumQuality): void {
                        $quality->whereNull('predictions.data_quality')
                            ->orWhere('predictions.data_quality', '>=', $minimumQuality);
                    }));

            $limit = ! empty($filters['league']) || ! empty($filters['q']) ? null : 60;

            return $query
                ->addSelect(['desk_score' => $deskScore])
                ->orderByDesc('desk_score')
                ->orderBy('kickoff_at')
                ->when($limit !== null, fn (Builder $inner) => $inner->limit($limit))
                ->pluck('fixtures.id')
                ->all();
        };

        // League/search results must reflect freshly generated predictions
        // immediately; prediction batches run continuously and a cached list
        // would otherwise show fewer fixtures than the league count above it.
        $ids = ! empty($filters['league']) || ! empty($filters['q'])
            ? $loadIds()
            : Cache::remember($cacheKey, now()->addMinutes(5), $loadIds);

        $fixtures = Fixture::query()
            ->whereIn('id', $ids)
            ->withExists('predictions')
            ->withExists(['analysis as has_analysis' => fn ($analysis) => $analysis
                ->where('status', PredictionAnalysis::STATUS_COMPLETED)
                ->whereNotNull('payload')])
            ->with([
                'league',
                'homeTeam',
                'awayTeam',
                'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
            ])
            ->get()
            ->sortBy(fn (Fixture $fixture): int => array_search($fixture->id, $ids, true) ?: 0)
            ->values();

        // "Strongest first" is a board of publishable calls. Fixtures whose
        // only rows are below the reliability floor still open by deep link,
        // but they must not fill the list with pending cards. If nothing is
        // publishable yet, keep the full list so the desk is not blank.
        $withPicks = $fixtures
            ->filter(fn (Fixture $fixture): bool => $fixture->recommendedPredictions->isNotEmpty())
            ->values();

        if ($withPicks->isNotEmpty()) {
            $fixtures = $withPicks;
        }

        $filterFixture = function (Fixture $fixture) use ($access, $user): void {
            $allRecommended = $fixture->recommendedPredictions;
            $accessible = $access->accessiblePredictions($allRecommended, $user);
            $fixture->setAttribute('has_premium_pick', $allRecommended->isNotEmpty() && $accessible->isEmpty());
            $fixture->setRelation('recommendedPredictions', $accessible);
        };

        $fixtures->each($filterFixture);

        $requestedId = (int) ($filters['fixture'] ?? 0);
        $selected = $requestedId > 0 ? $fixtures->firstWhere('id', $requestedId) : null;

        if ($selected === null && $requestedId > 0) {
            $selected = Fixture::query()
                ->forSport($activeSport)
                ->with([
                    'league',
                    'homeTeam',
                    'awayTeam',
                    'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
                ])
                ->find($requestedId);
        }

        $selected ??= $fixtures->first();

        if ($selected) {
            $selected->loadMissing([
                'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
            ]);
            $filterFixture($selected);
        }

        $markets = PredictionMarket::query()->active()->get();
        $builderIds = collect((array) session('builder.selections', []))->map(fn ($id): int => (int) $id);
        $slipSelections = Prediction::query()
            ->with(['fixture.homeTeam', 'fixture.awayTeam', 'fixture.league', 'market'])
            ->whereIn('id', $builderIds)
            ->get()
            ->filter(fn (Prediction $prediction): bool => $access->canAccessPrediction($prediction, $user))
            ->values();

        $selectedAnalysis = $selected ? $analysisService->forFixture($selected) : null;

        $bookmakerManager = app(BookmakerManager::class);
        $enabledBookmakers = BookmakerIntegration::where('is_enabled', true)->orderBy('name')->get();
        $bookmakers = $enabledBookmakers
            ->filter(function (BookmakerIntegration $bookmaker) use ($slipSelections, $bookmakerManager): bool {
                return $slipSelections->isNotEmpty() && $slipSelections->every(
                    function (Prediction $prediction) use ($bookmaker, $bookmakerManager): bool {
                        $fixture = $prediction->fixture;
                        $market = $prediction->market;

                        if (! $fixture || ! $market) {
                            return false;
                        }

                        return in_array(
                            $bookmaker->slug,
                            $bookmakerManager->directBookmakersForSelection(
                                $fixture,
                                (string) $market->code,
                                $prediction->outcome_code,
                                $prediction->line,
                            ),
                            true,
                        );
                    },
                );
            })
            ->values();

        if ($bookmakers->isEmpty() && $slipSelections->isNotEmpty()) {
            $supportedByBookmaker = $enabledBookmakers
                ->mapWithKeys(fn (BookmakerIntegration $integration): array => [
                    $integration->slug => $bookmakerManager->supportedMarketCodes($integration),
                ])
                ->all();

            $bookmakers = $enabledBookmakers->filter(function (BookmakerIntegration $bookmaker) use ($slipSelections, $enabledBookmakers, $supportedByBookmaker): bool {
                $supported = $supportedByBookmaker[$bookmaker->slug] ?? [];

                return $slipSelections->every(function (Prediction $prediction) use ($bookmaker, $supported, $enabledBookmakers, $supportedByBookmaker): bool {
                    $market = $prediction->market;
                    $fixture = $prediction->fixture;

                    if (! $market || ! $fixture || ! in_array($market->code, $supported, true)) {
                        return false;
                    }

                    $supportingCount = $enabledBookmakers->filter(
                        fn (BookmakerIntegration $integration): bool => in_array(
                            $market->code,
                            $supportedByBookmaker[$integration->slug] ?? [],
                            true,
                        ),
                    )->count();

                    if ($supportingCount < 2) {
                        return false;
                    }

                    if (! $fixture->kickoff_at?->lte(now()->addDays(BettingSlipService::BOOKMAKER_LISTING_WINDOW_DAYS))) {
                        return false;
                    }

                    $snapshot = data_get($fixture->external_payload ?? [], 'odds_bookmakers.'.$bookmaker->slug);

                    return ! (is_array($snapshot)
                        && ($snapshot['markets_complete'] ?? false) === true
                        && MarketAvailability::supportsSelection(
                            $fixture,
                            $bookmaker->slug,
                            $market->code,
                            $prediction->outcome_code,
                            $prediction->line,
                        ) === false);
                });
            })->values();
        }

        return view('home', [
            'fixtures' => $fixtures,
            'selected' => $selected,
            'selectedAnalysis' => $selectedAnalysis,
            'selectedMarkets' => $this->selectedMarkets($selected, $user, $access),
            'selectedPrediction' => $selected ? $access->bestAccessiblePrediction($selected, $user) : null,
            'slipSelections' => $slipSelections,
            'leagues' => League::filterOptions(fn (Builder $query) => $query
                ->openForPredictions()
                ->forSport($activeSport)
                ->when(
                    $useDemo,
                    fn (Builder $inner) => $inner->demo(),
                    fn (Builder $inner) => $inner->real(),
                )
                ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData()), $activeSport),
            'activeSport' => $activeSport,
            'bookmakers' => $bookmakers,
            'markets' => $markets,
            'stats' => $analytics->platformStats(),
            'keystone' => $keystone->board($user),
            'filters' => $filters,
            'dataMode' => $useDemo ? 'demo' : 'live',
            'sampleFallback' => $sampleFallback,
        ]);
    }

    /**
     * @return Collection<int, Collection<int, Prediction>>
     */
    private function selectedMarkets(?Fixture $fixture, ?User $user, PlanAccessService $access): Collection
    {
        if (! $fixture) {
            return collect();
        }

        $fixture->load([
            'predictions' => fn ($query) => $query->with('market')->orderByDesc('probability'),
        ]);

        $predictions = $access->accessiblePredictions($fixture->predictions, $user);
        $reliable = $predictions
            ->filter(fn (Prediction $prediction): bool => $prediction->hasReliableData())
            ->values();
        $fixture->setAttribute('has_unreliable_predictions', $predictions->isNotEmpty() && $reliable->isEmpty());
        $fixture->setRelation('predictions', $reliable);

        $preferred = ['match_result', 'double_chance', 'btts', 'over_under_1_5', 'over_under_2_5', 'over_under_3_5', 'ht_result', 'htft'];

        $groups = $reliable
            ->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active)
            ->groupBy('prediction_market_id')
            ->sortBy(fn (Collection $group) => $group->first()->market->sort_order);

        $ordered = collect($preferred)
            ->map(fn (string $code) => $groups->first(fn (Collection $group): bool => $group->first()->market->code === $code))
            ->filter()
            ->values();

        return ($ordered->isNotEmpty() ? $ordered : $groups->values())
            ->take(6);
    }
}
