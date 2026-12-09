@extends('layouts.admin')

@section('title', 'Control centre')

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
                'backgroundColor' => '#4c8795',
                'borderRadius' => 6,
                'maxBarThickness' => 24,
            ]],
        ],
        'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['grid' => ['display' => false]], 'y' => ['beginAtZero' => true, 'max' => 100, 'grid' => ['color' => 'rgba(28,30,25,.07)']]]],
    ] : null;
@endphp

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[25px] font-bold text-white">Platform overview</h2>
            <p class="mt-1 text-xs text-slate-500">Operational status, prediction performance and system activity.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.predictions.generate') }}">@csrf<button class="btn-secondary btn-sm"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i> Generate predictions</button></form>
            <a href="{{ route('admin.fixtures.index') }}" class="btn-primary btn-sm"><i data-lucide="calendar-days" class="h-3.5 w-3.5"></i> Manage fixtures</a>
        </div>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Upcoming fixtures" :value="number_format($counts['upcoming'])" icon="calendar-days" :note="$counts['fixtures'].' fixtures total'" />
        <x-stat-card label="AI prediction rows" :value="number_format($counts['predictions'])" icon="brain" tone="sky" note="Across all active markets" />
        <x-stat-card label="Settled accuracy" :value="$overview['total'] > 0 ? $overview['accuracy'] : '—'" :suffix="$overview['total'] > 0 ? '%' : ''" icon="gauge" tone="amber" :note="$overview['total'].' settled outcomes'" />
        <x-stat-card label="Betting slips" :value="number_format($counts['slips'])" icon="file-text" tone="slate" :note="$counts['confirmed_codes'].' confirmed codes'" />
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-[1.4fr_0.6fr]">
        <div class="space-y-5">
            <div class="surface p-5">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="font-display text-[16px] font-bold text-white">Accuracy trend</h3>
                        <p class="mt-0.5 text-[10px] text-slate-500">Last 30 days, settled outcomes only.</p>
                    </div>
                    <a href="{{ route('admin.accuracy') }}" class="text-[11px] font-semibold text-electric-300">Full report</a>
                </div>
                @if ($timelineChart)
                    <div class="mt-4 h-56"><canvas data-chart="{{ json_encode($timelineChart) }}" aria-label="Admin accuracy trend"></canvas></div>
                @else
                    <div class="mt-4 flex h-56 flex-col items-center justify-center rounded-xl border border-dashed border-white/10 bg-white/[0.02]">
                        <i data-lucide="bar-chart-3" class="h-6 w-6 text-slate-600"></i>
                        <p class="mt-2 text-xs text-slate-500">No settled results yet.</p>
                    </div>
                @endif
            </div>

            <div class="surface p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-display text-[16px] font-bold text-white">Market performance</h3>
                    <span class="text-[10px] text-slate-500">Top 8 by volume</span>
                </div>
                @if ($marketChart)
                    <div class="mt-4 h-56"><canvas data-chart="{{ json_encode($marketChart) }}" aria-label="Market accuracy chart"></canvas></div>
                @else
                    <div class="mt-4 flex h-56 flex-col items-center justify-center rounded-xl border border-dashed border-white/10 bg-white/[0.02]">
                        <i data-lucide="layers" class="h-6 w-6 text-slate-600"></i>
                        <p class="mt-2 text-xs text-slate-500">Market performance appears after settlement.</p>
                    </div>
                @endif
            </div>

            <div class="surface overflow-hidden">
                <div class="flex items-center justify-between border-b border-white/[0.07] p-5">
                    <h3 class="font-display text-[16px] font-bold text-white">Recent API activity</h3>
                    <a href="{{ route('admin.logs.index') }}" class="text-[11px] font-semibold text-electric-300">All logs</a>
                </div>
                <div class="divide-y divide-white/[0.05]">
                    @forelse ($recentLogs as $log)
                        <div class="flex items-center gap-3 px-5 py-3">
                            <span class="h-1.5 w-1.5 rounded-full {{ $log->success ? 'bg-electric-400' : 'bg-rose-400' }}"></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs text-slate-300">{{ $log->provider }} · {{ $log->endpoint }}</p>
                                <p class="text-[10px] text-slate-500">{{ $log->created_at?->format('d M, H:i:s') }} · {{ $log->duration_ms }}ms</p>
                            </div>
                            <span class="font-mono text-[10px] {{ $log->success ? 'text-electric-300' : 'text-rose-300' }}">{{ $log->status_code ?? 'ERR' }}</span>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-xs text-slate-500">No API calls recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="space-y-5">
            <div class="surface p-5">
                <div class="flex items-center justify-between">
                    <h3 class="font-display text-[16px] font-bold text-white">AI engine</h3>
                    <span class="badge {{ ($engine['available'] ?? false) ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-rose-400/20 bg-rose-400/10 text-rose-300 ring-rose-400/20' }}">{{ ($engine['available'] ?? false) ? 'Online' : 'Offline' }}</span>
                </div>
                <div class="mt-4 space-y-2 text-[11px]">
                    <div class="flex justify-between"><span class="text-slate-500">Service</span><span class="font-mono text-slate-300">{{ $engine['service'] ?? 'unavailable' }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Model</span><span class="font-mono text-slate-300">{{ $engine['model_version'] ?? ($engine['version'] ?? '—') }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Status</span><span class="text-slate-300">{{ $engine['status'] ?? 'unavailable' }}</span></div>
                </div>
                @if (! ($engine['available'] ?? false))
                    <p class="mt-3 rounded-lg border border-rose-400/15 bg-rose-500/[0.05] p-2.5 text-[10px] leading-relaxed text-rose-200/80">{{ $engine['error'] ?? 'Start the FastAPI service to generate predictions.' }}</p>
                @endif
                <a href="{{ route('admin.ai.index') }}" class="btn-secondary btn-sm mt-4 w-full">Open AI controls</a>
            </div>

            <div class="surface p-5">
                <div class="flex items-center justify-between">
                    <h3 class="font-display text-[16px] font-bold text-white">Newest members</h3>
                    <a href="{{ route('admin.users.index') }}" class="text-[11px] font-semibold text-electric-300">Manage</a>
                </div>
                <div class="mt-3 space-y-2">
                    @forelse ($recentUsers as $user)
                        <div class="flex items-center gap-2.5 rounded-lg border border-white/[0.06] bg-white/[0.02] p-2.5">
                            <span class="grid h-7 w-7 place-items-center rounded-lg bg-white/[0.05] text-[9px] font-bold text-slate-300">{{ $user->initials() }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs text-white">{{ $user->name }}</p>
                                <p class="truncate text-[10px] text-slate-500">{{ $user->email }}</p>
                            </div>
                            <span class="badge border-white/10 bg-white/[0.04] text-slate-400 ring-white/10 !text-[8px]">{{ $user->role?->name ?? 'Member' }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-center text-xs text-slate-500">No users.</p>
                    @endforelse
                </div>
            </div>

            <div class="surface p-5">
                <h3 class="font-display text-[16px] font-bold text-white">Quick actions</h3>
                <div class="mt-3 grid gap-2">
                    <a href="{{ route('admin.fixtures.create') }}" class="admin-link border border-white/[0.06]"><i data-lucide="plus" class="h-4 w-4"></i> Add fixture</a>
                    <a href="{{ route('admin.integrations.football') }}" class="admin-link border border-white/[0.06]"><i data-lucide="database" class="h-4 w-4"></i> Sync football data</a>
                    <a href="{{ route('admin.results.index') }}" class="admin-link border border-white/[0.06]"><i data-lucide="circle-check" class="h-4 w-4"></i> Settle results</a>
                    <a href="{{ route('admin.settings.index') }}" class="admin-link border border-white/[0.06]"><i data-lucide="settings" class="h-4 w-4"></i> Platform settings</a>
                </div>
            </div>
        </div>
    </div>
@endsection
