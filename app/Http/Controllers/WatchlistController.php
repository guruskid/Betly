<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\WatchedFixture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WatchlistController extends Controller
{
    public function index(Request $request): View
    {
        $fixtures = $request->user()
            ->watchedFixtures()
            ->upcoming()
            ->real()
            ->where('fixtures.kickoff_at', '>=', now())
            ->with(['league', 'homeTeam', 'awayTeam', 'recommendedPredictions.market'])
            ->orderBy('kickoff_at')
            ->paginate(20);

        return view('dashboard.watchlist.index', ['fixtures' => $fixtures]);
    }

    public function toggle(Request $request, Fixture $fixture): RedirectResponse
    {
        $attributes = [
            'user_id' => $request->user()->id,
            'fixture_id' => $fixture->id,
        ];

        $watched = WatchedFixture::query()->where($attributes)->first();

        if ($watched !== null) {
            $watched->delete();

            return back()->with('success', 'Fixture removed from your watchlist.');
        }

        WatchedFixture::create($attributes);

        return back()->with('success', 'Fixture added to your watchlist.');
    }
}
