<?php

namespace App\Http\Controllers;

use App\Models\League;
use App\Models\PredictionMarket;
use App\Models\SavedFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SavedFilterController extends Controller
{
    public function index(Request $request): View
    {
        return view('dashboard.saved-filters.index', [
            'savedFilters' => $request->user()->savedFilters()->latest()->paginate(20),
            'leagues' => League::active()->orderBy('name')->get(['id', 'name', 'country']),
            'markets' => PredictionMarket::active()->orderBy('sort_order')->get(['id', 'code', 'name']),
            'currentFilters' => $request->only(['q', 'league', 'date', 'market', 'confidence', 'custom_date']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('saved_filters', 'name')->where('user_id', $request->user()->id),
            ],
            'filters' => ['required', 'array:q,league,date,market,confidence,custom_date'],
            'filters.q' => ['nullable', 'string', 'max:100'],
            'filters.league' => ['nullable', 'integer', 'exists:leagues,id'],
            'filters.date' => ['nullable', 'string', 'max:30'],
            'filters.market' => ['nullable', 'string', 'max:50'],
            'filters.confidence' => ['nullable', 'in:high,medium,low'],
            'filters.custom_date' => ['nullable', 'date'],
        ]);

        $request->user()->savedFilters()->create($validated);

        return back()->with('success', 'Prediction filter saved.');
    }

    public function destroy(Request $request, SavedFilter $savedFilter): RedirectResponse
    {
        abort_unless($savedFilter->user_id === $request->user()->id, 404);

        $savedFilter->delete();

        return back()->with('success', 'Saved filter deleted.');
    }
}
