@extends('layouts.admin')

@section('title', 'Results & settlement')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Results & settlement</h2>
            <p class="mt-1 text-xs text-slate-500">Settling writes an immutable result and history snapshot. Settled predictions are never modified.</p>
        </div>
        <a href="{{ route('admin.accuracy') }}" class="btn-secondary btn-sm"><i data-lucide="gauge" class="h-3.5 w-3.5"></i> Accuracy report</a>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Settled outcomes" :value="number_format($overview['total'])" icon="check-circle-2" />
        <x-stat-card label="Accuracy" :value="$overview['total'] > 0 ? $overview['accuracy'] : '—'" :suffix="$overview['total'] > 0 ? '%' : ''" icon="gauge" tone="amber" />
        <x-stat-card label="Pending" :value="number_format($overview['pending'])" icon="clock" tone="sky" />
        <x-stat-card label="Void" :value="number_format($overview['void'])" icon="scale" tone="slate" />
    </div>

    <form method="GET" action="{{ route('admin.results.index') }}" class="mt-5 flex flex-wrap gap-2">
        <select name="league" class="select h-9 w-44 text-xs">
            <option value="">All leagues</option>
            @foreach ($leagues as $league)
                <option value="{{ $league->id }}" @selected((string) ($filters['league'] ?? '') === (string) $league->id)>{{ $league->name }}</option>
            @endforeach
        </select>
        <select name="settled" class="select h-9 w-36 text-xs">
            <option value="">Any settlement</option>
            <option value="1" @selected(($filters['settled'] ?? '') === '1')>Settled</option>
            <option value="0" @selected(($filters['settled'] ?? '') === '0')>Unsettled</option>
        </select>
        <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
    </form>

    <div class="table-shell mt-4 overflow-x-auto">
        <table class="w-full min-w-[840px] text-left text-xs">
            <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                <tr>
                    <th class="px-5 py-3 font-semibold">Fixture</th>
                    <th class="px-3 py-3 font-semibold">League</th>
                    <th class="px-3 py-3 text-center font-semibold">Score</th>
                    <th class="px-3 py-3 text-center font-semibold">Predictions</th>
                    <th class="px-3 py-3 text-center font-semibold">Resolved</th>
                    <th class="px-3 py-3 text-center font-semibold">Won</th>
                    <th class="px-5 py-3 text-right font-semibold">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.05]">
                @forelse ($fixtures as $fixture)
                    <tr class="transition hover:bg-white/[0.02]">
                        <td class="px-5 py-3">
                            <a href="{{ route('predictions.show', $fixture) }}" class="font-medium text-white hover:text-electric-200">{{ $fixture->fixtureLabel() }}</a>
                            <p class="text-[10px] text-slate-500">{{ $fixture->kickoff_at->format('d M Y, H:i') }}</p>
                        </td>
                        <td class="px-3 py-3 text-slate-400">{{ $fixture->league->short_name }}</td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $fixture->scoreline() }}</td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $fixture->predictions_count }}</td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $fixture->resolved_predictions_count }}</td>
                        <td class="px-3 py-3 text-center font-mono text-electric-300">{{ $fixture->won_predictions_count }}</td>
                        <td class="px-5 py-3 text-right">
                            <form method="POST" action="{{ route('admin.results.settle', $fixture) }}" class="inline">
                                @csrf
                                <button type="submit" class="btn-secondary btn-sm" @disabled($fixture->resolved_predictions_count >= $fixture->predictions_count && $fixture->predictions_count > 0)>
                                    <i data-lucide="circle-check" class="h-3.5 w-3.5"></i> Settle
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">No finished fixtures match those filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $fixtures->links() }}</div>

    <div class="surface mt-5 overflow-hidden">
        <div class="border-b border-white/[0.07] p-5">
            <h3 class="font-display text-[16px] font-bold text-white">Recently archived outcomes</h3>
        </div>
        <div class="divide-y divide-white/[0.05]">
            @forelse ($history as $row)
                <div class="flex items-center gap-3 px-5 py-3">
                    <span class="badge {{ $row->status->badgeClasses() }}">{{ $row->status->label() }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs text-slate-300">{{ $row->fixture_label }}</p>
                        <p class="text-[10px] text-slate-500">{{ $row->market_name }}: {{ $row->outcome_label }} · {{ number_format((float) $row->probability, 1) }}%</p>
                    </div>
                    <span class="text-[10px] text-slate-500">{{ $row->settled_at?->format('d M, H:i') }}</span>
                </div>
            @empty
                <p class="px-5 py-8 text-center text-xs text-slate-500">No archived outcomes yet.</p>
            @endforelse
        </div>
    </div>
@endsection
