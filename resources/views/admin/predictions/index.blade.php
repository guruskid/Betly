@extends('layouts.admin')

@section('title', 'AI predictions')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">AI predictions</h2>
            <p class="mt-1 text-xs text-slate-500">{{ number_format($predictions->total()) }} rows. Review model output, confidence and settlement state.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('admin.ai.index') }}" class="btn-secondary btn-sm"><i data-lucide="cpu" class="h-3.5 w-3.5"></i> Engine</a>
            <form method="POST" action="{{ route('admin.predictions.generate') }}">@csrf<button class="btn-primary btn-sm"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i> Generate</button></form>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-2 text-[10px] text-slate-500">
        <span class="badge {{ ($engine['available'] ?? false) ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-rose-400/20 bg-rose-400/10 text-rose-300 ring-rose-400/20' }}">{{ ($engine['available'] ?? false) ? 'Engine online' : 'Engine offline' }}</span>
        <span>{{ $engine['model_version'] ?? 'No model loaded' }}</span>
    </div>

    <form method="GET" action="{{ route('admin.predictions.index') }}" class="mt-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search fixture" class="input h-9 w-44 text-xs">
        <select name="market" class="select h-9 w-40 text-xs">
            <option value="">All markets</option>
            @foreach ($markets as $market)
                <option value="{{ $market->code }}" @selected(($filters['market'] ?? '') === $market->code)>{{ $market->name }}</option>
            @endforeach
        </select>
        <select name="confidence" class="select h-9 w-30 text-xs">
            <option value="">Any confidence</option>
            @foreach (['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['confidence'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="experimental" class="select h-9 w-32 text-xs">
            <option value="">All models</option>
            <option value="1" @selected(($filters['experimental'] ?? '') === '1')>Experimental</option>
            <option value="0" @selected(($filters['experimental'] ?? '') === '0')>Calibrated</option>
        </select>
        <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
    </form>

    <div class="table-shell mt-4 overflow-x-auto">
        <table class="w-full min-w-[960px] text-left text-xs">
            <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                <tr>
                    <th class="px-5 py-3 font-semibold">Fixture</th>
                    <th class="px-3 py-3 font-semibold">Market / outcome</th>
                    <th class="px-3 py-3 text-right font-semibold">Probability</th>
                    <th class="px-3 py-3 text-center font-semibold">Confidence</th>
                    <th class="px-3 py-3 text-center font-semibold">Model</th>
                    <th class="px-3 py-3 text-center font-semibold">Result</th>
                    <th class="px-5 py-3 text-right font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.05]">
                @forelse ($predictions as $prediction)
                    <tr class="transition hover:bg-white/[0.02]">
                        <td class="px-5 py-3">
                            <a href="{{ route('predictions.show', $prediction->fixture) }}" class="font-medium text-white hover:text-electric-200">{{ $prediction->fixture->fixtureLabel() }}</a>
                            <p class="text-[10px] text-slate-500">{{ $prediction->fixture->league->short_name }} · {{ $prediction->fixture->kickoff_at->format('d M, H:i') }}</p>
                        </td>
                        <td class="px-3 py-3">
                            <p class="text-slate-300">{{ $prediction->outcome_label }} @if($prediction->is_recommended)<span class="ml-1 text-[9px] uppercase text-electric-400">top</span>@endif</p>
                            <p class="text-[10px] text-slate-500">{{ $prediction->market->name }}</p>
                        </td>
                        <td class="px-3 py-3 text-right font-mono font-semibold text-white">{{ number_format((float) $prediction->probability, 1) }}%</td>
                        <td class="px-3 py-3 text-center"><x-confidence-badge :confidence="$prediction->confidence" class="!px-2 !py-0.5 !text-[8px]" /></td>
                        <td class="px-3 py-3 text-center text-[10px] {{ $prediction->is_experimental ? 'text-amber-300' : 'text-electric-300' }}">{{ $prediction->is_experimental ? 'Experimental' : 'Calibrated' }}</td>
                        <td class="px-3 py-3 text-center">
                            @if ($prediction->result)
                                <span class="badge {{ $prediction->result->status->badgeClasses() }}">{{ $prediction->result->status->label() }}</span>
                            @else
                                <span class="text-[10px] text-slate-600">Pending</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('predictions.show', $prediction->fixture) }}" class="icon-btn h-8 w-8" title="View analysis"><i data-lucide="eye" class="h-3.5 w-3.5"></i></a>
                                @if (! $prediction->isLocked())
                                    <form method="POST" action="{{ route('admin.predictions.destroy', $prediction) }}" onsubmit="return confirm('Delete this prediction row?')">
                                        @csrf @method('DELETE')
                                        <button class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" title="Delete"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">No prediction rows match those filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $predictions->links() }}</div>
@endsection
