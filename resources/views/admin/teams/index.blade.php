@extends('layouts.admin')

@section('title', 'Teams')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Teams</h2>
            <p class="mt-1 text-xs text-slate-500">{{ number_format($teams->total()) }} teams. Logos, provider mapping and availability.</p>
        </div>
        <div class="flex gap-2">
            <form method="GET" action="{{ route('admin.teams.index') }}"><input type="search" name="q" value="{{ $search }}" placeholder="Search teams" class="input h-9 w-44 text-xs"></form>
            <a href="{{ route('admin.teams.create') }}" class="btn-primary btn-sm"><i data-lucide="plus" class="h-3.5 w-3.5"></i> Add team</a>
        </div>
    </div>

    <div class="table-shell mt-5 overflow-x-auto">
        <table class="w-full min-w-[680px] text-left text-xs">
            <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                <tr>
                    <th class="px-5 py-3 font-semibold">Team</th>
                    <th class="px-3 py-3 font-semibold">Country</th>
                    <th class="px-3 py-3 text-center font-semibold">Fixtures</th>
                    <th class="px-3 py-3 text-center font-semibold">Active</th>
                    <th class="px-5 py-3 text-right font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.05]">
                @forelse ($teams as $team)
                    <tr class="transition hover:bg-white/[0.02]">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2.5">
                                <x-team-crest :team="$team" size="sm" />
                                <div>
                                    <p class="font-medium text-white">{{ $team->name }}</p>
                                    <p class="text-[10px] text-slate-500">{{ $team->short_name }} @if($team->provider_id) · API {{ $team->provider_id }} @endif</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-3 text-slate-400">{{ $team->country ?? '—' }}</td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $team->home_fixtures_count + $team->away_fixtures_count }}</td>
                        <td class="px-3 py-3 text-center"><span class="badge {{ $team->is_active ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-white/10 bg-white/[0.04] text-slate-400 ring-white/10' }}">{{ $team->is_active ? 'Active' : 'Off' }}</span></td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('admin.teams.edit', $team) }}" class="icon-btn h-8 w-8" title="Edit"><i data-lucide="pencil" class="h-3.5 w-3.5"></i></a>
                                <form method="POST" action="{{ route('admin.teams.destroy', $team) }}" onsubmit="return confirm('Delete this team?')">
                                    @csrf @method('DELETE')
                                    <button class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" title="Delete"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">No teams found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $teams->links() }}</div>
@endsection
