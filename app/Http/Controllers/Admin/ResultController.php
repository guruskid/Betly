<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FixtureStatus;
use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Models\League;
use App\Models\PredictionHistory;
use App\Services\AuditService;
use App\Services\Prediction\PredictionAnalyticsService;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ResultController extends Controller
{
    public function index(Request $request, PredictionAnalyticsService $analytics): View
    {
        $filters = $request->validate([
            'league' => ['nullable', 'integer', 'exists:leagues,id'],
            'settled' => ['nullable', 'in:0,1'],
        ]);

        $fixtures = Fixture::query()
            ->where('status', FixtureStatus::Finished->value)
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->withCount([
                'predictions',
                'predictions as resolved_predictions_count' => fn ($query) => $query->whereHas('result'),
                'predictions as won_predictions_count' => fn ($query) => $query->whereHas('result', fn ($result) => $result->where('status', 'won')),
            ])
            ->when($filters['league'] ?? null, fn ($query, $league) => $query->where('league_id', $league))
            ->when(isset($filters['settled']), fn ($query) => $filters['settled'] === '1'
                ? $query->whereHas('predictions', fn ($prediction) => $prediction->whereHas('result'))
                : $query->whereHas('predictions', fn ($prediction) => $prediction->whereDoesntHave('result')))
            ->orderByDesc('kickoff_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.results.index', [
            'fixtures' => $fixtures,
            'leagues' => League::active()->get(),
            'filters' => $filters,
            'overview' => $analytics->overview(),
            'history' => PredictionHistory::latest('settled_at')->limit(10)->get(),
        ]);
    }

    public function settle(Request $request, Fixture $fixture, PredictionSettlementService $settlement, PredictionAnalyticsService $analytics, AuditService $audit): RedirectResponse
    {
        if ($fixture->status !== FixtureStatus::Finished) {
            return back()->with('error', 'Only finished fixtures can be settled.');
        }

        $count = $settlement->settleFixture($fixture);
        $analytics->clearCache();
        $audit->record('fixture.settled', $fixture, null, ['settled_predictions' => $count], $request);

        return back()->with('success', "{$count} prediction outcomes settled immutably.");
    }
}
