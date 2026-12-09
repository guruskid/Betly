@extends('layouts.dashboard')

@section('title', 'My prediction history')

@section('dashboard')
    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Settled saved picks" :value="number_format($personal['total'])" icon="check-circle-2" />
        <x-stat-card label="Won" :value="number_format($personal['wins'])" icon="trophy" tone="amber" />
        <x-stat-card label="Personal accuracy" :value="$personal['total'] > 0 ? $personal['accuracy'] : '—'" :suffix="$personal['total'] > 0 ? '%' : ''" icon="gauge" :note="'Won ÷ settled; ' . $personal['losses'] . ' lost'" />
    </div>

    <div class="mt-6 surface overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-white/[0.07] p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-display text-[18px] font-bold text-white">Saved prediction history</h2>
                <p class="mt-1 text-[11px] text-slate-500">Only picks you saved are included. Historical results are immutable.</p>
            </div>
            <form method="GET" action="{{ route('dashboard.history') }}" class="flex items-center gap-2">
                <select name="status" class="select h-9 text-xs">
                    <option value="">All statuses</option>
                    @foreach (['pending' => 'Pending', 'won' => 'Won', 'lost' => 'Lost', 'void' => 'Void'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
            </form>
        </div>

        @if ($saved->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-xs">
                    <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Match</th>
                            <th class="px-3 py-3 font-semibold">Prediction</th>
                            <th class="px-3 py-3 font-semibold">Kick-off</th>
                            <th class="px-3 py-3 text-right font-semibold">Probability</th>
                            <th class="px-5 py-3 text-right font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @foreach ($saved as $item)
                            @php $prediction = $item->prediction; $fixture = $prediction->fixture; @endphp
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-5 py-3.5">
                                    <a href="{{ route('predictions.show', $fixture) }}" class="font-medium text-white hover:text-electric-200">{{ $fixture->fixtureLabel() }}</a>
                                    <p class="text-[10px] text-slate-500">{{ $fixture->league->name }}</p>
                                </td>
                                <td class="px-3 py-3.5">
                                    <p class="text-slate-300">{{ $prediction->outcome_label }}</p>
                                    <p class="text-[10px] text-slate-500">{{ $prediction->market->name }}</p>
                                </td>
                                <td class="px-3 py-3.5 text-slate-400">{{ $fixture->kickoff_at->format('d M Y, H:i') }}</td>
                                <td class="px-3 py-3.5 text-right font-mono font-semibold text-white">{{ number_format((float) $prediction->probability, 1) }}%</td>
                                <td class="px-5 py-3.5 text-right">
                                    <span class="badge {{ $prediction->result?->status->badgeClasses() ?? 'border-sky-400/20 bg-sky-400/10 text-sky-300 ring-sky-400/25' }}">{{ $prediction->result?->status->label() ?? 'Pending' }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $saved->links() }}</div>
        @else
            <x-empty-state class="border-0 bg-transparent" icon="clock" title="No saved prediction history" description="Save picks from match analysis to build a personal, verifiable record." action-label="Browse predictions" :action-url="route('predictions.index')" />
        @endif
    </div>
@endsection
