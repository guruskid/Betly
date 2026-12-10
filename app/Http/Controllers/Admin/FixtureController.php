<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FixtureStatus;
use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use App\Services\AuditService;
use App\Services\Football\FootballDataService;
use App\Services\Prediction\PredictionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FixtureController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'league' => ['nullable', 'integer', 'exists:leagues,id'],
            'status' => ['nullable', 'string', 'max:20'],
        ]);

        $fixtures = Fixture::query()
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->withCount('predictions')
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(function ($inner) use ($search): void {
                $inner->whereHas('homeTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('awayTeam', fn ($team) => $team->where('name', 'like', "%{$search}%"));
            }))
            ->when($filters['league'] ?? null, fn ($query, $league) => $query->where('league_id', $league))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('kickoff_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.fixtures.index', [
            'fixtures' => $fixtures,
            'filters' => $filters,
            'leagues' => League::active()->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.fixtures.form', [
            'fixture' => new Fixture(['kickoff_at' => now()->addDay(), 'status' => FixtureStatus::Scheduled]),
            'leagues' => League::active()->get(),
            'teams' => Team::active()->orderBy('name')->get(),
            'statuses' => FixtureStatus::cases(),
        ]);
    }

    public function store(Request $request, FootballDataService $football, AuditService $audit): RedirectResponse
    {
        $fixture = Fixture::create($this->validated($request));

        if ($fixture->status === FixtureStatus::Finished && $fixture->home_score !== null) {
            $football->recordTeamForm($fixture);
        }

        $audit->record('fixture.created', $fixture, null, $audit->snapshot($fixture), $request);

        return redirect()->route('admin.fixtures.index')->with('success', 'Fixture created.');
    }

    public function edit(Fixture $fixture): View
    {
        return view('admin.fixtures.form', [
            'fixture' => $fixture,
            'leagues' => League::active()->get(),
            'teams' => Team::active()->orderBy('name')->get(),
            'statuses' => FixtureStatus::cases(),
        ]);
    }

    public function update(Request $request, Fixture $fixture, FootballDataService $football, AuditService $audit): RedirectResponse
    {
        $before = $audit->snapshot($fixture);
        $fixture->update($this->validated($request, $fixture));

        if ($fixture->status === FixtureStatus::Finished && $fixture->home_score !== null) {
            $football->recordTeamForm($fixture);
        }

        $audit->record('fixture.updated', $fixture, $before, $audit->snapshot($fixture), $request);

        return redirect()->route('admin.fixtures.index')->with('success', 'Fixture updated.');
    }

    public function destroy(Request $request, Fixture $fixture, AuditService $audit): RedirectResponse
    {
        if ($fixture->predictions()->whereNotNull('locked_at')->exists()) {
            return back()->with('error', 'This fixture has locked predictions and cannot be deleted.');
        }

        $before = $audit->snapshot($fixture);
        $fixture->delete();
        $audit->record('fixture.deleted', $fixture, $before, null, $request);

        return redirect()->route('admin.fixtures.index')->with('success', 'Fixture deleted.');
    }

    public function generate(Request $request, Fixture $fixture, PredictionService $predictions, AuditService $audit): RedirectResponse
    {
        try {
            $result = $predictions->generateForFixtures(collect([$fixture]));
        } catch (\Throwable $exception) {
            return back()->with('error', 'Prediction generation failed: '.$exception->getMessage());
        }

        $audit->record('fixture.predictions_generated', $fixture, null, [
            'predictions' => $result['predictions'],
            'errors' => count($result['errors']),
        ], $request);

        return back()->with(
            $result['errors'] === [] ? 'success' : 'warning',
            $result['errors'] === []
                ? "Generated {$result['predictions']} prediction rows."
                : 'Partial generation: '.implode(' ', $result['errors']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Fixture $fixture = null): array
    {
        $data = $request->validate([
            'league_id' => ['required', 'integer', 'exists:leagues,id'],
            'home_team_id' => ['required', 'integer', 'exists:teams,id'],
            'away_team_id' => ['required', 'integer', 'exists:teams,id', 'different:home_team_id'],
            'kickoff_at' => ['required', 'date'],
            'status' => ['required', Rule::enum(FixtureStatus::class)],
            'home_score' => ['nullable', 'integer', 'min:0', 'max:99'],
            'away_score' => ['nullable', 'integer', 'min:0', 'max:99'],
            'ht_home_score' => ['nullable', 'integer', 'min:0', 'max:99'],
            'ht_away_score' => ['nullable', 'integer', 'min:0', 'max:99'],
            'venue' => ['nullable', 'string', 'max:150'],
            'round' => ['nullable', 'string', 'max:80'],
            'is_featured' => ['nullable', 'boolean'],
            'provider_id' => ['nullable', 'string', 'max:100', Rule::unique('fixtures', 'provider_id')->ignore($fixture?->id)],
        ]);

        if ($data['status'] === FixtureStatus::Finished->value && ($data['home_score'] === null || $data['away_score'] === null)) {
            throw ValidationException::withMessages(['home_score' => 'Finished fixtures require both scores.']);
        }

        $data['is_featured'] = $request->boolean('is_featured');

        return $data;
    }
}
