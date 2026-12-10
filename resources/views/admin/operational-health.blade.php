@extends('layouts.admin')

@section('title', 'Operational health')

@section('content')
    <div>
        <h2 class="font-display text-[21px] font-bold text-white">Operational health</h2>
        <p class="mt-1 text-xs text-slate-500">Non-secret connectivity, queue, provider and prediction status.</p>
    </div>

    @php
        $checks = [
            'Database' => $health['database']['ok'] ? 'Connected · '.$health['database']['connection'] : 'Unavailable',
            'Cache' => $health['cache']['ok'] ? 'Connected · '.$health['cache']['store'] : 'Unavailable',
            'AI engine' => ($health['ai_engine']['available'] ?? false) ? 'Available' : 'Unavailable',
            'Football provider' => ($health['football_provider']['configured'] ? 'Configured' : 'Demo mode').' · '.$health['football_provider']['provider'],
            'SportAPI lineups' => ($health['sportapi']['configured'] ? 'Configured' : 'Not configured').' · '.number_format($health['sportapi']['fixtures_with_lineups']).' fixtures',
        ];
    @endphp

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($checks as $label => $value)
            <div class="surface p-4">
                <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-sm font-semibold text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <section class="surface p-5">
            <h3 class="font-display text-base font-bold text-white">Queues and predictions</h3>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-xs">
                <div class="rounded-lg bg-white/[0.03] p-3"><dt class="text-slate-500">Queued jobs</dt><dd class="mt-1 text-lg font-bold text-white">{{ number_format($health['queue']['queued']) }}</dd></div>
                <div class="rounded-lg bg-white/[0.03] p-3"><dt class="text-slate-500">Failed jobs</dt><dd class="mt-1 text-lg font-bold {{ $health['queue']['failed'] ? 'text-rose-300' : 'text-white' }}">{{ number_format($health['queue']['failed']) }}</dd></div>
                <div class="rounded-lg bg-white/[0.03] p-3"><dt class="text-slate-500">Upcoming fixtures</dt><dd class="mt-1 text-lg font-bold text-white">{{ number_format($health['predictions']['upcoming']) }}</dd></div>
                <div class="rounded-lg bg-white/[0.03] p-3"><dt class="text-slate-500">Missing predictions</dt><dd class="mt-1 text-lg font-bold {{ $health['predictions']['upcoming_without_predictions'] ? 'text-amber-300' : 'text-white' }}">{{ number_format($health['predictions']['upcoming_without_predictions']) }}</dd></div>
                <div class="rounded-lg bg-white/[0.03] p-3"><dt class="text-slate-500">Finished / pending</dt><dd class="mt-1 text-lg font-bold text-white">{{ number_format($health['predictions']['finished_with_pending']) }}</dd></div>
                <div class="rounded-lg bg-white/[0.03] p-3"><dt class="text-slate-500">Pending history</dt><dd class="mt-1 text-lg font-bold text-white">{{ number_format($health['predictions']['pending_history']) }}</dd></div>
            </dl>
            <p class="mt-3 text-[10px] text-slate-500">Oldest queued job: {{ $health['queue']['oldest_at']?->format('d M Y, H:i:s') ?? 'none' }}.</p>
        </section>

        <section class="surface p-5">
            <h3 class="font-display text-base font-bold text-white">Provider activity</h3>
            <div class="mt-4 space-y-3 text-xs">
                <div><span class="text-slate-500">Latest fixture sync</span><p class="mt-1 text-slate-200">{{ $health['latest_sync']['fixture_at'] ? \Illuminate\Support\Carbon::parse($health['latest_sync']['fixture_at'])->format('d M Y, H:i:s') : 'No sync recorded' }}</p></div>
                <div><span class="text-slate-500">Latest SportAPI sync</span><p class="mt-1 text-slate-200">{{ $health['sportapi']['last_sync_at'] ? \Illuminate\Support\Carbon::parse($health['sportapi']['last_sync_at'])->format('d M Y, H:i:s') : 'No sync recorded' }}</p><p class="mt-1 text-[10px] text-slate-500">{{ number_format($health['sportapi']['lineup_rows']) }} lineup rows stored</p></div>
                @if ($log = $health['latest_sync']['api_log'])
                    <div><span class="text-slate-500">Latest API call</span><p class="mt-1 text-slate-200">{{ $log->provider }} · {{ $log->endpoint }}</p><p class="mt-1 text-[10px] {{ $log->success ? 'text-emerald-300' : 'text-rose-300' }}">{{ $log->status_code ?? 'ERR' }} · {{ $log->duration_ms }}ms</p></div>
                @else
                    <p class="text-slate-500">No API log recorded.</p>
                @endif
            </div>
        </section>
    </div>

    <div class="surface mt-5 overflow-hidden">
        <div class="border-b border-white/[0.07] p-5"><h3 class="font-display text-base font-bold text-white">Recent administrative activity</h3></div>
        <div class="divide-y divide-white/[0.05]">
            @forelse ($health['recent_audit'] as $entry)
                <div class="flex items-center justify-between gap-3 px-5 py-3 text-xs">
                    <div><p class="text-slate-200">{{ $entry->action }}</p><p class="mt-0.5 text-[10px] text-slate-500">{{ $entry->user?->name ?? 'System' }} · {{ class_basename($entry->auditable_type ?? '') }} #{{ $entry->auditable_id ?? '—' }}</p></div>
                    <time class="text-[10px] text-slate-500">{{ $entry->created_at->format('d M, H:i') }}</time>
                </div>
            @empty
                <p class="px-5 py-8 text-center text-xs text-slate-500">No audit activity recorded.</p>
            @endforelse
        </div>
    </div>
@endsection
