<?php

namespace App\Http\Controllers;

use App\Models\Prediction;
use App\Models\SavedPrediction;
use App\Services\Billing\PlanAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SavedPredictionController extends Controller
{
    public function index(Request $request, PlanAccessService $access): View
    {
        $saved = SavedPrediction::query()
            ->with(['prediction.fixture.league', 'prediction.fixture.homeTeam', 'prediction.fixture.awayTeam', 'prediction.market', 'prediction.result'])
            ->where('user_id', $request->user()->id)
            ->when(! $access->hasPremium($request->user()), fn ($query) => $query->whereHas(
                'prediction.market',
                fn ($market) => $market->whereIn('code', config('plans.free_markets', [])),
            ))
            ->latest()
            ->paginate(12);

        return view('dashboard.saved', ['saved' => $saved]);
    }

    public function store(Request $request, Prediction $prediction, PlanAccessService $access): RedirectResponse
    {
        $prediction->loadMissing('market');

        if (! $access->canAccessPrediction($prediction, $request->user())) {
            return back()->with('error', 'That market is part of Pro access. Upgrade to save it.');
        }

        SavedPrediction::firstOrCreate([
            'user_id' => $request->user()->id,
            'prediction_id' => $prediction->id,
        ]);

        return back()->with('success', 'Prediction saved to your dashboard.');
    }

    public function destroy(Request $request, Prediction $prediction): RedirectResponse
    {
        SavedPrediction::where('user_id', $request->user()->id)
            ->where('prediction_id', $prediction->id)
            ->delete();

        return back()->with('success', 'Prediction removed from saved items.');
    }
}
