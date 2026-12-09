@extends('layouts.admin')

@section('title', 'Model accuracy')

@php
    $timelineChart = $timeline->isNotEmpty() ? [
        'type' => 'line',
        'data' => [
            'labels' => $timeline->pluck('label'),
            'datasets' => [[
                'label' => 'Accuracy %',
                'data' => $timeline->pluck('accuracy'),
                'borderColor' => '#2e8b5a',
                'backgroundColor' => 'rgba(46,139,90,.10)',
                'fill' => true,
                'tension' => 0.35,
                'pointRadius' => 2,
                'borderWidth' => 2,
            ]],
        ],
        'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['grid' => ['display' => false]], 'y' => ['beginAtZero' => true, 'max' => 100, 'grid' => ['color' => 'rgba(28,30,25,.07)']]]],
    ] : null;

    $marketChart = $byMarket->isNotEmpty() ? [
        'type' => 'bar',
        'data' => [
            'labels' => $byMarket->pluck('market'),
            'datasets' => [[
                'label' => 'Accuracy %',
                'data' => $byMarket->pluck('accuracy'),
                'backgroundColor' => '#2e8b5a',
                'borderRadius' => 6,
                'maxBarThickness' => 24,
            ]],
        ],
        'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'max' => 100, 'grid' => ['color' => 'rgba(28,30,25,.07)']], 'y' => ['grid' => ['display' => false]]]],
    ] : null;
@endphp

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Model accuracy</h2>
            <p class="mt-1 text-xs text-slate-500">Verified settled outcomes only. Void is excluded from every accuracy denominator.</p>
        </div>
        <div class="flex gap-2">
            @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $value => $label)
                <a href="{{ route('admin.accuracy', ['period' => $value]) }}" class="chip {{ $period === $value ? 'chip-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Overall accuracy" :value="$overview['total'] > 0 ? $overview['accuracy'] : '—'" :suffix="$overview['total'] > 0 ? '%' : ''" icon="gauge" :note="$overview['wins'].' won of '.$overview['total'].' settled'" />
        <x-stat-card label="Settled" :value="number_format($overview['total'])" icon="check-circle-2" tone="sky" />
        <x-stat-card label="Pending" :value="number_format($overview['pending'])" icon="clock" tone="amber" />
        <x-stat-card label="Void" :value="number_format($overview['void'])" icon="scale" tone="slate" />
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-[1.3fr_0.7fr]">
        <div class="surface p-5">
            <div class="flex items-center justify-between">
                <h3 class="font-display text-[16px] font-bold text-white">Accuracy trend</h3>
                <span class="text-[10px] text-slate-500">{{ ucfirst($period) }}</span>
            </div>
            @if ($timelineChart)
                <div class="mt-4 h-64"><canvas data-chart="{{ json_encode($timelineChart) }}" aria-label="Accuracy trend"></canvas></div>
            @else
                <div class="mt-4 flex h-64 flex-col items-center justify-center rounded-xl border border-dashed border-white/10 bg-white/[0.02]">
                    <i data-lucide="bar-chart-3" class="h-6 w-6 text-slate-600"></i>
                    <p class="mt-2 text-xs text-slate-500">No settled outcomes in this period.</p>
                </div>
            @endif
        </div>

        <div class="surface p-5">
            <h3 class="font-display text-[16px] font-bold text-white">By confidence</h3>
            <div class="mt-4 space-y-4">
                @forelse ($byConfidence as $row)
                    <div>
                        <div class="flex items-center justify-between">
                            <x-confidence-badge :confidence="$row['confidence']" />
                            <span class="font-mono text-xs font-semibold text-white">{{ $row['accuracy'] }}%</span>
                        </div>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/[0.07]"><div class="h-full rounded-full bg-electric-400" style="width: {{ $row['accuracy'] }}%"></div></div>
                        <p class="mt-1 text-[9px] text-slate-600">{{ $row['wins'] }} / {{ $row['total'] }} settled</p>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-500">No confidence data yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <div class="surface p-5">
            <h3 class="font-display text-[16px] font-bold text-white">By market</h3>
            @if ($marketChart)
                <div class="mt-4 h-80"><canvas data-chart="{{ json_encode($marketChart) }}" aria-label="Market accuracy"></canvas></div>
            @else
                <p class="py-10 text-center text-xs text-slate-500">No market data yet.</p>
            @endif
        </div>
        <div class="surface p-5">
            <h3 class="font-display text-[16px] font-bold text-white">By league</h3>
            <div class="mt-4 space-y-3">
                @forelse ($byLeague as $row)
                    <div class="flex items-center justify-between gap-3 rounded-lg border border-white/[0.06] bg-white/[0.02] px-3 py-2.5">
                        <span class="truncate text-xs text-slate-300">{{ $row['league'] }}</span>
                        <div class="flex items-center gap-3 text-[10px]">
                            <span class="text-slate-500">{{ $row['wins'] }}/{{ $row['total'] }}</span>
                            <span class="font-mono font-semibold text-electric-300">{{ $row['accuracy'] }}%</span>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-500">No league outcomes yet.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
