<?php

namespace App\Http\Controllers;

use App\Enums\FixtureStatus;
use App\Models\BookmakerIntegration;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Prediction\PredictionAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request, PredictionAnalyticsService $analytics, PlanAccessService $access): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'league' => ['nullable', 'integer', 'exists:leagues,id'],
            'date' => ['nullable', 'in:all,today,tomorrow,weekend'],
            'confidence' => ['nullable', 'in:high,medium,low'],
            'fixture' => ['nullable', 'integer', 'exists:fixtures,id'],
        ]);

        $dataMode = SystemSetting::get('football.data_mode', config('football.active_key') ? 'live' : 'demo');

        // The desk is a today-first view. When the request does not choose a
        // date, show today if anything is scheduled; otherwise show the next
        // upcoming fixtures so the page is never needlessly blank.
        if (($filters['date'] ?? null) === null) {
            $filters['date'] = Fixture::query()
                ->upcoming()
                ->whereDate('kickoff_at', Carbon::today())
                ->exists()
                    ? 'today'
                    : 'all';
        }

        $buildQuery = function (bool $demo) use ($filters) {
            $query = Fixture::query()
                ->upcoming()
                ->when($demo, fn ($query) => $query->demo(), fn ($query) => $query->real())
                ->with([
                    'league',
                    'homeTeam',
                    'awayTeam',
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

        // Rank by the desk's own scoring, computed in SQL: confidence weight +
        // probability + a bonus for informative markets, minus penalties for
        // over-confident novelty lines and near-coin-flips. Ordering by raw
        // probability alone surfaced "Under 3.5 goals" for every match.
        //
        // The subquery scans every upcoming fixture, so only the ordered ids are
        // cached; prediction batches run every half hour, hence the short TTL.
        $cacheKey = 'home:desk:'.md5(json_encode($filters).'|'.($useDemo ? 'demo' : 'live'));

        $ids = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($query): array {
            $deskScore = Prediction::query()
                ->selectRaw(
                    'MAX((CASE predictions.confidence WHEN ? THEN 100 WHEN ? THEN 10 ELSE 0.1 END)'
                    .' + (predictions.probability / 100)'
                    .' + (CASE prediction_markets.code WHEN ? THEN 1.0 WHEN ? THEN 0.4 WHEN ? THEN 0.2 ELSE 0 END)'
                    .' - (CASE WHEN predictions.probability > 85 THEN ((predictions.probability - 85) / 15) * 20 ELSE 0 END)'
                    .' - (CASE WHEN predictions.probability < 30 THEN ((30 - predictions.probability) / 30) * 5 ELSE 0 END))',
                    ['high', 'medium', 'match_result', 'btts', 'double_chance'],
                )
                ->join('prediction_markets', 'prediction_markets.id', '=', 'predictions.prediction_market_id')
                ->whereColumn('predictions.fixture_id', 'fixtures.id')
                ->where('predictions.is_recommended', true);

            return $query
                ->addSelect(['desk_score' => $deskScore])
                // In-play matches stay at the top of the desk so they are never
                // pushed out by a stronger-looking fixture later in the week.
                ->orderByRaw('CASE WHEN fixtures.status IN (?, ?) THEN 0 ELSE 1 END', [
                    FixtureStatus::Live->value,
                    FixtureStatus::Halftime->value,
                ])
                ->orderByDesc('desk_score')
                ->orderBy('kickoff_at')
                ->limit(60)
                ->pluck('fixtures.id')
                ->all();
        });

        $fixtures = Fixture::query()
            ->whereIn('id', $ids)
            ->with([
                'league',
                'homeTeam',
                'awayTeam',
                'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
            ])
            ->get()
            ->sortBy(fn (Fixture $fixture): int => array_search($fixture->id, $ids, true) ?: 0)
            ->values();

        $filterFixture = function (Fixture $fixture) use ($access, $user): void {
            $allRecommended = $fixture->recommendedPredictions;
            $accessible = $access->accessiblePredictions($allRecommended, $user);
            $fixture->setAttribute('has_premium_pick', $allRecommended->isNotEmpty() && $accessible->isEmpty());
            $fixture->setRelation('recommendedPredictions', $accessible);
        };

        $fixtures->each($filterFixture);

        $selected = $fixtures->firstWhere('id', (int) ($filters['fixture'] ?? 0)) ?? $fixtures->first();

        if (! $selected && ! empty($filters['fixture'])) {
            $selected = Fixture::query()
                ->with([
                    'league',
                    'homeTeam',
                    'awayTeam',
                    'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
                ])
                ->find($filters['fixture']);
        }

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

        return view('home', [
            'fixtures' => $fixtures,
            'selected' => $selected,
            'selectedMarkets' => $this->selectedMarkets($selected, $user, $access),
            'selectedPrediction' => $selected ? $access->bestAccessiblePrediction($selected, $user) : null,
            'slipSelections' => $slipSelections,
            'leagues' => League::active()->get(['id', 'name', 'country', 'logo_url']),
            'bookmakers' => BookmakerIntegration::where('is_enabled', true)->orderBy('name')->get(),
            'markets' => $markets,
            'stats' => $analytics->platformStats(),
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
        $fixture->setRelation('predictions', $predictions);

        $preferred = ['match_result', 'double_chance', 'btts', 'over_under_2_5', 'over_under_3_5', 'ht_result', 'htft'];

        $groups = $predictions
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
