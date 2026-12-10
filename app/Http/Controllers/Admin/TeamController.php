<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();

        return view('admin.teams.index', [
            'teams' => Team::query()
                ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
                ->withCount(['homeFixtures', 'awayFixtures'])
                ->orderBy('name')
                ->paginate(25)
                ->withQueryString(),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('admin.teams.form', ['team' => new Team]);
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $this->validated($request);
        $data['slug'] = Str::slug($data['name']).'-'.Str::lower(Str::random(4));
        $team = Team::create($data);
        $audit->record('team.created', $team, null, $audit->snapshot($team), $request);

        return redirect()->route('admin.teams.index')->with('success', 'Team created.');
    }

    public function edit(Team $team): View
    {
        return view('admin.teams.form', ['team' => $team]);
    }

    public function update(Request $request, Team $team, AuditService $audit): RedirectResponse
    {
        $before = $audit->snapshot($team);
        $team->update($this->validated($request, $team));
        $audit->record('team.updated', $team, $before, $audit->snapshot($team), $request);

        return redirect()->route('admin.teams.index')->with('success', 'Team updated.');
    }

    public function destroy(Request $request, Team $team, AuditService $audit): RedirectResponse
    {
        if ($team->homeFixtures()->exists() || $team->awayFixtures()->exists()) {
            return back()->with('error', 'This team has fixtures and cannot be deleted.');
        }

        $before = $audit->snapshot($team);
        $team->delete();
        $audit->record('team.deleted', $team, $before, null, $request);

        return redirect()->route('admin.teams.index')->with('success', 'Team deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Team $team = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'country' => ['nullable', 'string', 'max:100'],
            'logo_url' => ['nullable', 'string', 'max:255'],
            'venue' => ['nullable', 'string', 'max:150'],
            'founded' => ['nullable', 'integer', 'min:1850', 'max:2100'],
            'is_active' => ['nullable', 'boolean'],
            'provider_id' => ['nullable', 'string', 'max:100', Rule::unique('teams', 'provider_id')->ignore($team?->id)],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
