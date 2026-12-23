<?php

namespace App\Http\Controllers;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\BettingSlip;
use App\Models\Fixture;
use App\Models\SavedPrediction;
use App\Services\Billing\PlanAccessService;
use App\Services\NotificationAccessService;
use App\Services\Prediction\PredictionAnalyticsService;
use App\Support\SportCatalog;
use App\Support\SportFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        PredictionAnalyticsService $analytics,
        PlanAccessService $access,
        NotificationAccessService $notifications,
    ): View {
        $user = $request->user();

        $saved = SavedPrediction::query()
            ->with(['prediction.fixture.homeTeam', 'prediction.fixture.awayTeam', 'prediction.market', 'prediction.result'])
            ->where('user_id', $user->id)
            ->when(! $access->hasPremium($user), fn ($query) => $query->whereHas(
                'prediction.market',
                fn ($market) => $market->whereIn('code', config('plans.free_markets', [])),
            ))
            ->latest()
            ->limit(6)
            ->get();

        $personal = $this->personalAccuracy($user->id);

        $slips = BettingSlip::query()
            ->with('bookmaker')
            ->where('user_id', $user->id)
            ->latest()
            ->limit(5)
            ->get();

        $watchlist = $user->watchedFixtures()
            ->upcoming()
            ->real()
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderBy('kickoff_at')
            ->limit(3)
            ->get();

        $unreadNotifications = $notifications
            ->filter($user->unreadNotifications()->latest()->limit(20)->get(), $user)
            ->take(3);

        $followedTeamIds = $user->followedTeams()->pluck('teams.id');
        $followedLeagueIds = $user->followedLeagues()->pluck('leagues.id');

        // The dashboard "add" buttons only work for fixtures that are still
        // open. The upcoming scope also contains live matches, which would
        // render an add button that always fails with "no longer open".
        //
        // Pull a small batch for each enabled sport and interleave them so the
        // four-card panel still shows one pick from every configured sport.
        $feedBase = fn (): Builder => Fixture::query()
            ->where('status', FixtureStatus::Scheduled->value)
            ->where('kickoff_at', '>', Fixture::predictionCutoff())
            ->whereHas('predictions', fn (Builder $prediction) => $prediction
                ->where('is_recommended', true)
                ->where('confidence', 'high')
                ->reliableData())
            ->with([
                'league',
                'homeTeam',
                'awayTeam',
                'predictions.market',
                'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
            ]);

        $prioritiseFollowed = function (Builder $query) use ($followedTeamIds, $followedLeagueIds): void {
            if ($followedTeamIds->isEmpty() && $followedLeagueIds->isEmpty()) {
                return;
            }

            $conditions = [];
            $bindings = [];

            if ($followedTeamIds->isNotEmpty()) {
                $placeholders = $followedTeamIds->map(fn (): string => '?')->implode(',');
                $conditions[] = "home_team_id IN ({$placeholders})";
                $conditions[] = "away_team_id IN ({$placeholders})";
                $bindings = [...$bindings, ...$followedTeamIds->all(), ...$followedTeamIds->all()];
            }

            if ($followedLeagueIds->isNotEmpty()) {
                $conditions[] = 'league_id IN ('.$followedLeagueIds->map(fn (): string => '?')->implode(',').')';
                $bindings = [...$bindings, ...$followedLeagueIds->all()];
            }

            $query->orderByRaw('CASE WHEN '.implode(' OR ', $conditions).' THEN 0 ELSE 1 END', $bindings);
        };

        $sportBatches = [];

        foreach (SportCatalog::keys() as $sport) {
            $query = SportFeed::forSport($feedBase(), $sport);
            $prioritiseFollowed($query);
            $sportBatches[$sport] = $query->orderBy('kickoff_at')->limit(6)->get();
        }

        $fixtures = collect();
        $rounds = collect($sportBatches)->map->count()->max() ?? 0;

        for ($round = 0; $round < $rounds; $round++) {
            foreach ($sportBatches as $batch) {
                if (isset($batch[$round])) {
                    $fixtures->push($batch[$round]);
                }
            }
        }

        $recommendations = $fixtures
            ->map(fn (Fixture $fixture) => $access->bestAccessiblePrediction($fixture, $user))
            ->filter(fn ($prediction) => $prediction !== null && $prediction->confidence === PredictionConfidence::High)
            ->take(max(4, count(SportCatalog::keys())))
            ->values();

        return view('dashboard.index', [
            'saved' => $saved,
            'slips' => $slips,
            'watchlist' => $watchlist,
            'unreadNotifications' => $unreadNotifications,
            'unreadNotificationsCount' => $notifications
                ->filter($user->unreadNotifications()->get(), $user)
                ->count(),
            'personal' => $personal,
            'recommendations' => $recommendations,
            'platform' => $analytics->platformStats(),
            'builderCount' => count((array) Session::get('builder.selections', [])),
            'slipIds' => collect((array) Session::get('builder.selections', []))
                ->map(fn ($id): int => (int) $id)
                ->all(),
        ]);
    }

    public function history(Request $request, PlanAccessService $access): View
    {
        $user = $request->user();

        $saved = SavedPrediction::query()
            ->with(['prediction.fixture.league', 'prediction.fixture.homeTeam', 'prediction.fixture.awayTeam', 'prediction.market', 'prediction.result'])
            ->where('user_id', $user->id)
            ->when(! $access->hasPremium($user), fn ($query) => $query->whereHas(
                'prediction.market',
                fn ($market) => $market->whereIn('code', config('plans.free_markets', [])),
            ))
            ->when($request->input('status'), function ($query, $status): void {
                $query->whereHas('prediction.result', fn ($result) => $result->where('status', $status));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('dashboard.history', [
            'saved' => $saved,
            'personal' => $this->personalAccuracy($user->id),
        ]);
    }

    /**
     * @return array<string, int|float>
     */
    private function personalAccuracy(int $userId): array
    {
        $rows = SavedPrediction::query()
            ->join('predictions', 'saved_predictions.prediction_id', '=', 'predictions.id')
            ->join('prediction_results', 'predictions.id', '=', 'prediction_results.prediction_id')
            ->where('saved_predictions.user_id', $userId)
            ->whereIn('prediction_results.status', ['won', 'lost'])
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN prediction_results.status = 'won' THEN 1 ELSE 0 END) as wins")
            ->first();

        $total = (int) ($rows->total ?? 0);
        $wins = (int) ($rows->wins ?? 0);

        return [
            'total' => $total,
            'wins' => $wins,
            'losses' => $total - $wins,
            'accuracy' => $total > 0 ? round(($wins / $total) * 100, 1) : 0.0,
        ];
    }
}
