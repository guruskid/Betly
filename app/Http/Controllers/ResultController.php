<?php

namespace App\Http\Controllers;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Services\Billing\PlanAccessService;
use App\Support\MarketUi;
use App\Support\SportCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ResultController extends Controller
{
    /**
     * Broad groups that can still be used as a market filter value.
     *
     * @var array<int, string>
     */
    private const MARKET_CATEGORIES = ['result', 'goals', 'halftime', 'score', 'corners', 'cards'];

    public function index(Request $request, PlanAccessService $access): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'league' => ['nullable', 'integer'],
            'market' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:pending,won,lost,void'],
            'source' => ['nullable', 'in:live,backtest,all'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sport' => ['nullable', 'string', 'max:30'],
        ]);

        $activeSport = SportCatalog::resolve($filters['sport'] ?? null);
        $filters['sport'] = $activeSport;
        $status = $filters['status'] ?? null;
        $user = $request->user();
        $marketCodes = $access->hasPremium($user) ? null : config('plans.free_markets', []);
        $marketNames = $marketCodes === null
            ? []
            : array_values(array_unique(array_merge(
                config('plans.free_market_names', []),
                PredictionMarket::query()->whereIn('code', $marketCodes)->pluck('name')->all(),
            )));

        // Show the settled live record when one exists. Until the first live
        // picks finish, fall back to the retrospective model record so the
        // public history still answers "how did the model do on past games?".
        $backtestFallback = false;

        if (($filters['source'] ?? null) === null) {
            if ($status === 'pending') {
                $source = 'live';
            } else {
                $hasSettledLive = PredictionHistory::query()
                    ->where('sport', $activeSport)
                    ->where('is_backtest', false)
                    ->whereIn('status', ['won', 'lost', 'void'])
                    ->exists();

                $source = $hasSettledLive ? 'live' : 'backtest';
                $backtestFallback = ! $hasSettledLive;
            }
        } else {
            $source = $filters['source'];
        }

        $filters['source'] = $source;

        $history = PredictionHistory::query()
            ->where('sport', $activeSport)
            ->when($marketCodes !== null, fn ($query) => $query->where(function ($query) use ($marketCodes, $marketNames): void {
                $query->whereIn('snapshot->market_code', $marketCodes)
                    ->orWhereIn('market_name', $marketNames)
                    ->orWhereHas('prediction.market', fn ($market) => $market->whereIn('code', $marketCodes));
            }))
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $terms = Fixture::searchTerms($search);

                $query->where(function (Builder $inner) use ($terms): void {
                    foreach ($terms as $term) {
                        $inner->where('fixture_label', 'like', "%{$term}%");
                    }
                });
            })
            ->when($filters['league'] ?? null, fn ($query, $leagueId) => $query->where('league_id', $leagueId))
            ->when($filters['market'] ?? null, function ($query, string $market): void {
                // Accept either a specific market ("Total Goals 2.5") or one of
                // the broad categories used by the older filter values.
                if (in_array($market, self::MARKET_CATEGORIES, true)) {
                    $query->where('market_category', $market);
                } else {
                    $query->where('market_name', $market);
                }
            })
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('kickoff_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('kickoff_at', '<=', Carbon::parse($to)->endOfDay()))
            ->when($source === 'backtest', fn ($query) => $query->where('is_backtest', true))
            ->when($source === 'live', fn ($query) => $query->where('is_backtest', false))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when(! $status, fn ($query) => $query->whereIn('status', ['won', 'lost', 'void']))
            ->where('kickoff_at', '<=', now())
            ->where(function ($query): void {
                $query->where('status', '!=', 'void')
                    ->orWhere(function ($inner): void {
                        $inner->whereNotIn('snapshot->actual_outcome', [
                            'Goal timeline unavailable',
                            'Match statistics unavailable',
                            'Half-time score unavailable',
                        ]);
                    });
            })
            ->when($marketCodes === null, fn ($query) => $query->where('is_primary', true))
            ->when($marketCodes !== null, function ($query) use ($marketCodes, $marketNames, $status, $filters): void {
                // Free visitors still see one row per fixture: the highest
                // probability free-market pick, even when the overall model
                // top pick is a premium market. The comparison respects sport,
                // source, status and market filters.
                $query->whereNotExists(function ($sub) use ($marketCodes, $marketNames, $status, $filters): void {
                    $sub->selectRaw('1')
                        ->from('prediction_history as better')
                        ->whereColumn('better.fixture_id', 'prediction_history.fixture_id')
                        ->whereColumn('better.sport', 'prediction_history.sport')
                        ->whereColumn('better.is_backtest', 'prediction_history.is_backtest')
                        ->when($status, fn ($inner) => $inner->where('better.status', $status), fn ($inner) => $inner->whereIn('better.status', ['won', 'lost', 'void']))
                        ->when($filters['market'] ?? null, function ($inner, string $market): void {
                            if (in_array($market, self::MARKET_CATEGORIES, true)) {
                                $inner->where('better.market_category', $market);
                            } else {
                                $inner->where('better.market_name', $market);
                            }
                        })
                        ->where(function ($market) use ($marketCodes, $marketNames): void {
                            $market->whereIn('better.snapshot->market_code', $marketCodes)
                                ->orWhereIn('better.market_name', $marketNames);
                        })
                        ->where(function ($higher): void {
                            $higher->whereColumn('better.probability', '>', 'prediction_history.probability')
                                ->orWhere(function ($tie): void {
                                    $tie->whereColumn('better.probability', 'prediction_history.probability')
                                        ->whereColumn('better.id', '>', 'prediction_history.id');
                                });
                        });
                });
            })
            ->orderByDesc('kickoff_at')
            // The archive is ~125k rows; counting it on every page view cost
            // more than it was worth, and the UI only needs prev/next.
            ->simplePaginate(20)
            ->withQueryString();

        return view('results.index', [
            'history' => $history,
            'leagues' => League::filterOptions(
                fn (Builder $query) => $query->finished()->real()->forSport($activeSport),
                $activeSport,
            ),
            'activeSport' => $activeSport,
            'markets' => PredictionMarket::query()
                ->where('is_active', true)
                ->when($marketCodes !== null, fn ($query) => $query->whereIn('code', $marketCodes))
                ->orderBy('category')
                ->orderBy('name')
                ->get(['name', 'category']),
            'filters' => $filters,
            'backtestFallback' => $backtestFallback,
            'backtestCount' => PredictionHistory::query()
                ->where('sport', $activeSport)
                ->where('is_backtest', true)
                ->whereIn('status', ['won', 'lost', 'void'])
                ->when($marketCodes !== null, fn ($query) => $query->where(function ($query) use ($marketCodes, $marketNames): void {
                    $query->whereIn('snapshot->market_code', $marketCodes)
                        ->orWhereIn('market_name', $marketNames)
                        ->orWhereHas('prediction.market', fn ($market) => $market->whereIn('code', $marketCodes));
                }))
                ->count(),
            'dataMode' => SystemSetting::get('football.data_mode', 'demo'),
        ]);
    }

    /**
     * Full match result for a finished fixture: the final score, half-time
     * score, match statistics and how every published market call settled.
     */
    public function show(Request $request, Fixture $fixture, PlanAccessService $access): View
    {
        abort_unless($fixture->status === FixtureStatus::Finished, 404);

        $fixture->load([
            'league',
            'homeTeam',
            'awayTeam',
            'statistics.team',
            'predictions' => fn ($query) => $query
                ->where('is_recommended', true)
                ->with(['market', 'result'])
                ->orderByDesc('probability'),
        ]);

        $user = $request->user();
        $predictions = $access->accessiblePredictions($fixture->predictions, $user)
            ->filter(fn (Prediction $prediction): bool => $prediction->market !== null)
            ->values();

        $categoryLabels = MarketUi::categories();
        $categoryOrder = array_keys($categoryLabels);

        $predictionsByCategory = $predictions
            ->groupBy(fn (Prediction $prediction): string => $prediction->market->category ?: 'other')
            ->sortBy(function (Collection $group, string $category) use ($categoryOrder): int {
                $index = array_search($category, $categoryOrder, true);

                return $index === false ? 99 : (int) $index;
            });

        $statsByTeam = $fixture->statistics->keyBy('team_id');
        $homeStats = $statsByTeam[$fixture->home_team_id] ?? null;
        $awayStats = $statsByTeam[$fixture->away_team_id] ?? null;

        $resultLabel = null;
        if ($fixture->home_score !== null && $fixture->away_score !== null) {
            $resultLabel = match (true) {
                $fixture->home_score > $fixture->away_score => 'Home win',
                $fixture->home_score < $fixture->away_score => 'Away win',
                default => 'Draw',
            };
        }

        $won = $predictions->filter(fn (Prediction $prediction): bool => $prediction->result?->status->value === 'won')->count();
        $settled = $predictions->filter(fn (Prediction $prediction): bool => $prediction->result !== null && $prediction->result->status->isSettled())->count();

        return view('results.show', [
            'fixture' => $fixture,
            'predictions' => $predictions,
            'predictionsByCategory' => $predictionsByCategory,
            'categoryLabels' => $categoryLabels,
            'homeStats' => $homeStats,
            'awayStats' => $awayStats,
            'resultLabel' => $resultLabel,
            'wonCount' => $won,
            'settledCount' => $settled,
            'dataMode' => SystemSetting::get('football.data_mode', 'demo'),
        ]);
    }
}
