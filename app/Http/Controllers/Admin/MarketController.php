<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PredictionMarket;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MarketController extends Controller
{
    public function index(): View
    {
        return view('admin.markets.index', [
            'markets' => PredictionMarket::withCount('predictions')->orderBy('sort_order')->get(),
        ]);
    }

    public function update(Request $request, PredictionMarket $market, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
            'supports_direct_booking' => ['nullable', 'boolean'],
            'code' => ['required', 'string', 'max:50', Rule::unique('prediction_markets', 'code')->ignore($market->id)],
        ]);

        $before = $audit->snapshot($market);
        $market->update($validated + [
            'is_active' => $request->boolean('is_active'),
            'supports_direct_booking' => $request->boolean('supports_direct_booking'),
        ]);
        $audit->record('market.updated', $market, $before, $audit->snapshot($market), $request);

        return back()->with('success', 'Market updated.');
    }
}
