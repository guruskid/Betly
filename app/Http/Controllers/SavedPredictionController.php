<?php

namespace App\Http\Controllers;

use App\Models\Prediction;
use App\Models\SavedPrediction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SavedPredictionController extends Controller
{
    public function index(Request $request): View
    {
        $saved = SavedPrediction::query()
            ->with(['prediction.fixture.league', 'prediction.fixture.homeTeam', 'prediction.fixture.awayTeam', 'prediction.market', 'prediction.result'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(12);

        return view('dashboard.saved', ['saved' => $saved]);
    }

    public function store(Request $request, Prediction $prediction): RedirectResponse
    {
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
