<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = collect([
            route('home'),
            route('predictions.index'),
            route('live.index'),
            route('bookmakers.index'),
            route('results.index'),
            route('how-it-works'),
            route('responsible-gambling'),
            route('privacy'),
            route('terms'),
            route('support'),
        ]);

        $urls = $urls
            ->merge(Team::query()->where('is_active', true)->get(['slug'])->map(fn (Team $team) => route('teams.show', $team)))
            ->merge(League::query()->where('is_active', true)->get(['id'])->map(fn (League $league) => route('leagues.show', $league)))
            ->merge(
                Fixture::query()
                    ->upcoming()
                    ->real()
                    ->whereHas('predictions', fn ($query) => $query->where('is_recommended', true)->whereHas('market', fn ($market) => $market->where('is_active', true)))
                    ->latest('kickoff_at')
                    ->get(['id'])
                    ->map(fn (Fixture $fixture) => route('predictions.show', $fixture))
            )
            ->unique()
            ->values();

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
