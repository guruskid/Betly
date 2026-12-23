<?php

namespace App\Http\Controllers;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = collect([
            ['loc' => route('home')],
            ['loc' => route('predictions.index')],
            ['loc' => route('live.index')],
            ['loc' => route('analyzer.index')],
            ['loc' => route('bookmakers.index')],
            ['loc' => route('results.index')],
            ['loc' => route('pricing')],
            ['loc' => route('how-it-works')],
            ['loc' => route('responsible-gambling')],
            ['loc' => route('privacy')],
            ['loc' => route('terms')],
            ['loc' => route('support')],
        ]);

        $upcomingFixtures = Fixture::query()
            ->upcoming()
            ->real()
            ->withExists(['predictions as has_reliable_prediction' => fn ($query) => $query
                ->recommended()
                ->reliableData()
                ->whereHas('market', fn ($market) => $market->where('is_active', true))])
            ->get(['id', 'league_id', 'home_team_id', 'away_team_id', 'updated_at']);

        $recentFixtures = Fixture::query()
            ->real()
            ->where('status', FixtureStatus::Finished->value)
            ->where('kickoff_at', '>=', now()->subDays(30))
            ->get(['league_id', 'home_team_id', 'away_team_id']);

        $teamIds = $upcomingFixtures
            ->pluck('home_team_id')
            ->merge($upcomingFixtures->pluck('away_team_id'))
            ->merge($recentFixtures->pluck('home_team_id'))
            ->merge($recentFixtures->pluck('away_team_id'))
            ->filter()
            ->unique()
            ->values();

        $leagueIds = $upcomingFixtures
            ->pluck('league_id')
            ->merge($recentFixtures->pluck('league_id'))
            ->filter()
            ->unique()
            ->values();

        $urls = $urls
            ->merge(Team::query()
                ->where('is_active', true)
                ->whereIn('id', $teamIds)
                ->get(['id', 'slug', 'updated_at'])
                ->map(fn (Team $team): array => [
                    'loc' => route('teams.show', $team),
                    'lastmod' => $team->updated_at?->toAtomString(),
                ]))
            ->merge(League::query()
                ->where('is_active', true)
                ->whereIn('id', $leagueIds)
                ->get(['id', 'updated_at'])
                ->map(fn (League $league): array => [
                    'loc' => route('leagues.show', $league),
                    'lastmod' => $league->updated_at?->toAtomString(),
                ]))
            ->merge($upcomingFixtures
                ->filter(fn (Fixture $fixture): bool => (bool) $fixture->getAttribute('has_reliable_prediction'))
                ->map(fn (Fixture $fixture): array => [
                    'loc' => route('predictions.show', $fixture),
                    'lastmod' => $fixture->updated_at?->toAtomString(),
                ]))
            ->unique('loc')
            ->values();

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
