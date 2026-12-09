<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Services\Prediction\PredictionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PredictionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'market' => ['nullable', 'string', 'max:50'],
            'confidence' => ['nullable', 'in:high,medium,low'],
            'experimental' => ['nullable', 'in:0,1'],
        ]);

        $predictions = Prediction::query()
            ->with(['fixture.homeTeam', 'fixture.awayTeam', 'fixture.league', 'market', 'result'])
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereHas('fixture', fn ($fixture) => $fixture->where(function ($inner) use ($search): void {
                $inner->whereHas('homeTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('awayTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"));
            })))
            ->when($filters['market'] ?? null, fn ($query, $market) => $query->whereHas('market', fn ($marketQuery) => $marketQuery->where('code', $market)))
            ->when($filters['confidence'] ?? null, fn ($query, $confidence) => $query->where('confidence', $confidence))
            ->when(isset($filters['experimental']), fn ($query) => $query->where('is_experimental', (bool) $filters['experimental']))
            ->orderByDesc('generated_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.predictions.index', [
            'predictions' => $predictions,
            'markets' => PredictionMarket::active()->get(),
            'filters' => $filters,
            'engine' => app(PredictionService::class)->engineHealth(),
        ]);
    }

    public function destroy(Prediction $prediction): RedirectResponse
    {
        if ($prediction->isLocked()) {
            return back()->with('error', 'Locked predictions cannot be deleted.');
        }

        $prediction->delete();

        return back()->with('success', 'Prediction removed.');
    }

    public function generateAll(PredictionService $predictions): RedirectResponse
    {
        try {
            $result = $predictions->generateForUpcoming(96, false);
        } catch (\Throwable $exception) {
            return back()->with('error', 'Generation failed: '.$exception->getMessage());
        }

        return back()->with(
            $result['errors'] === [] ? 'success' : 'warning',
            "Processed {$result['fixtures']} fixtures and stored {$result['predictions']} rows. ".count($result['errors']).' errors.',
        );
    }
}
