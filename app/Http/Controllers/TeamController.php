<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Team;
use App\Services\Billing\PlanAccessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function show(Team $team, Request $request, PlanAccessService $access): View
    {
        $marketCodes = $access->hasPremium($request->user()) ? null : config('plans.free_markets', []);
        $involvingTeam = fn ($query) => $query
            ->where(fn ($inner) => $inner->where('home_team_id', $team->id)->orWhere('away_team_id', $team->id));

        $upcomingFixtures = Fixture::query()
            ->upcoming()
            ->real()
            ->where($involvingTeam)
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
            ->limit(6)
            ->get();

        $recentFixtures = Fixture::query()
            ->finished()
            ->real()
            ->where($involvingTeam)
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->latest('kickoff_at')
            ->limit(6)
            ->get();

        $recentPredictions = Prediction::query()
            ->recommended()
            ->whereHas('fixture', $involvingTeam)
            ->when($marketCodes !== null, fn ($query) => $query->whereHas('market', fn ($market) => $market->whereIn('code', $marketCodes)))
            ->with(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result'])
            ->orderByDesc('generated_at')
            ->limit(8)
            ->get();

        $team->load([
            'form' => fn ($query) => $query->with(['league', 'fixture.homeTeam', 'fixture.awayTeam'])->latest('played_at')->limit(10),
            'standings' => fn ($query) => $query->with('league')->latest('season')->orderBy('position'),
        ]);

        return view('teams.show', [
            'team' => $team,
            'upcomingFixtures' => $upcomingFixtures,
            'recentFixtures' => $recentFixtures,
            'recentPredictions' => $recentPredictions,
            'isFollowing' => $request->user()?->follows()
                ->where('followable_type', Team::class)
                ->where('followable_id', $team->id)
                ->exists() ?? false,
        ]);
    }
}
