<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\League;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeagueController extends Controller
{
    public function index(): View
    {
        return view('admin.leagues.index', [
            'leagues' => League::withCount('fixtures')->orderBy('priority')->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.leagues.form', ['league' => new League]);
    }

    public function store(Request $request): RedirectResponse
    {
        League::create($this->validated($request));

        return redirect()->route('admin.leagues.index')->with('success', 'League created.');
    }

    public function edit(League $league): View
    {
        return view('admin.leagues.form', ['league' => $league]);
    }

    public function update(Request $request, League $league): RedirectResponse
    {
        $league->update($this->validated($request, $league));

        return redirect()->route('admin.leagues.index')->with('success', 'League updated.');
    }

    public function destroy(League $league): RedirectResponse
    {
        if ($league->fixtures()->exists()) {
            return back()->with('error', 'This league has fixtures and cannot be deleted.');
        }

        $league->delete();

        return redirect()->route('admin.leagues.index')->with('success', 'League deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?League $league = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'max:100'],
            'logo_url' => ['nullable', 'string', 'max:255'],
            'season' => ['nullable', 'integer', 'min:1900', 'max:2200'],
            'priority' => ['required', 'integer', 'min:1', 'max:99'],
            'is_active' => ['nullable', 'boolean'],
            'provider_id' => ['nullable', 'string', 'max:100', Rule::unique('leagues', 'provider_id')->ignore($league?->id)],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
