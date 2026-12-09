@extends('layouts.admin')

@section('title', 'Fixtures')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Fixtures</h2>
            <p class="mt-1 text-xs text-slate-500">{{ number_format($fixtures->total()) }} fixtures. Generate predictions per match or sync from the provider.</p>
        </div>
        <a href="{{ route('admin.fixtures.create') }}" class="btn-primary btn-sm"><i data-lucide="plus" class="h-3.5 w-3.5"></i> Add fixture</a>
    </div>

    <form method="GET" action="{{ route('admin.fixtures.index') }}" class="mt-5 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search teams" class="input h-9 w-44 text-xs">
        <select name="league" class="select h-9 w-44 text-xs">
            <option value="">All leagues</option>
            @foreach ($leagues as $league)
                <option value="{{ $league->id }}" @selected((string) ($filters['league'] ?? '') === (string) $league->id)>{{ $league->name }}</option>
            @endforeach
        </select>
        <select name="status" class="select h-9 w-32 text-xs">
            <option value="">Any status</option>
            @foreach (\App\Enums\FixtureStatus::cases() as $status)
                <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
    </form>

    <div class="table-shell mt-4 overflow-x-auto">
        <table class="w-full min-w-[920px] text-left text-xs">
            <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                <tr>
                    <th class="px-5 py-3 font-semibold">Fixture</th>
                    <th class="px-3 py-3 font-semibold">League</th>
                    <th class="px-3 py-3 font-semibold">Kick-off</th>
                    <th class="px-3 py-3 text-center font-semibold">Status</th>
                    <th class="px-3 py-3 text-center font-semibold">Score</th>
                    <th class="px-3 py-3 text-center font-semibold">Picks</th>
                    <th class="px-5 py-3 text-right font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.05]">
                @forelse ($fixtures as $fixture)
                    <tr class="transition hover:bg-white/[0.02]">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2">
                                <x-team-crest :team="$fixture->homeTeam" size="xs" />
                                <x-team-crest :team="$fixture->awayTeam" size="xs" />
                                <div>
                                    <p class="font-medium text-white">{{ $fixture->homeTeam->short_name ?: $fixture->homeTeam->name }} vs {{ $fixture->awayTeam->short_name ?: $fixture->awayTeam->name }}</p>
                                    <p class="text-[10px] text-slate-500">{{ $fixture->round ?? '—' }} @if($fixture->provider_id) · API {{ $fixture->provider_id }} @endif</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-3 text-slate-400">{{ $fixture->league->short_name }}</td>
                        <td class="px-3 py-3 text-slate-400">{{ $fixture->kickoff_at->format('d M Y, H:i') }}</td>
                        <td class="px-3 py-3 text-center"><span class="badge {{ $fixture->status->badgeClasses() }}">{{ $fixture->status->label() }}</span></td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $fixture->scoreline() ?? '—' }}</td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $fixture->predictions_count }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('predictions.show', $fixture) }}" class="icon-btn h-8 w-8" title="Public analysis"><i data-lucide="eye" class="h-3.5 w-3.5"></i></a>
                                <form method="POST" action="{{ route('admin.fixtures.generate', $fixture) }}">@csrf<button class="icon-btn h-8 w-8" title="Generate predictions"><i data-lucide="sparkles" class="h-3.5 w-3.5"></i></button></form>
                                <a href="{{ route('admin.fixtures.edit', $fixture) }}" class="icon-btn h-8 w-8" title="Edit"><i data-lucide="pencil" class="h-3.5 w-3.5"></i></a>
                                <form method="POST" action="{{ route('admin.fixtures.destroy', $fixture) }}" onsubmit="return confirm('Delete this fixture and its unlocked predictions?')">
                                    @csrf @method('DELETE')
                                    <button class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" title="Delete"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">No fixtures found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $fixtures->links() }}</div>
@endsection
