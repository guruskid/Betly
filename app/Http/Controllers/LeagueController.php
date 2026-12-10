<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\TeamForm;
use App\Services\Billing\PlanAccessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeagueController extends Controller
{
    public function show(League $league, Request $request, PlanAccessService $access): View
    {
        $marketCodes = $access->hasPremium($request->user()) ? null : config('plans.free_markets', []);
        $upcomingFixtures = Fixture::query()
            ->upcoming()
            ->real()
            ->where('league_id', $league->id)
            ->with([
                'league',
                'homeTeam',
                'awayTeam',
                'recommendedPredictions' => fn ($relation) => $relation
                    ->when($marketCodes !== null, fn ($query) => $query->whereHas('market', fn ($market) => $market->whereIn('code', $marketCodes)))
                    ->with('market')
                    ->orderByDesc('probability'),
            ])
            ->orderBy('kickoff_at')
            ->limit(8)
            ->get();

        $recentFixtures = Fixture::query()
            ->finished()
            ->real()
            ->where('league_id', $league->id)
            ->with(['homeTeam', 'awayTeam'])
            ->latest('kickoff_at')
            ->limit(8)
            ->get();

        $recentPredictions = Prediction::query()
            ->recommended()
            ->whereHas('fixture', fn ($query) => $query->where('league_id', $league->id))
            ->when($marketCodes !== null, fn ($query) => $query->whereHas('market', fn ($market) => $market->whereIn('code', $marketCodes)))
            ->with(['fixture.homeTeam', 'fixture.awayTeam', 'market', 'result'])
            ->orderByDesc('generated_at')
            ->limit(10)
            ->get();

        $league->load([
            'standings' => fn ($query) => $query->with('team')->latest('season')->orderBy('position'),
        ]);

        $recentForm = TeamForm::query()
            ->where('league_id', $league->id)
            ->with('team')
            ->latest('played_at')
            ->limit(25)
            ->get()
            ->groupBy('team_id')
            ->map(fn ($entries) => $entries->take(5));

        return view('leagues.show', [
            'league' => $league,
            'upcomingFixtures' => $upcomingFixtures,
            'recentFixtures' => $recentFixtures,
            'recentPredictions' => $recentPredictions,
            'recentForm' => $recentForm,
            'isFollowing' => $request->user()?->follows()
                ->where('followable_type', League::class)
                ->where('followable_id', $league->id)
                ->exists() ?? false,
        ]);
    }
}
