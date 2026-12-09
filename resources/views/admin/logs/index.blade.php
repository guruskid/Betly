@extends('layouts.admin')

@section('title', 'System logs')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">System logs</h2>
            <p class="mt-1 text-xs text-slate-500">Provider and bookmaker API calls, plus the latest application log lines.</p>
        </div>
        <form method="GET" action="{{ route('admin.logs.index') }}" class="flex flex-wrap gap-2">
            <select name="provider" class="select h-9 w-44 text-xs">
                <option value="">All providers</option>
                @foreach ($providers as $provider)
                    <option value="{{ $provider }}" @selected(($filters['provider'] ?? '') === $provider)>{{ $provider }}</option>
                @endforeach
                <option value="bookmaker:sportybet" @selected(($filters['provider'] ?? '') === 'bookmaker:sportybet')>bookmaker:sportybet</option>
                <option value="bookmaker:bet9ja" @selected(($filters['provider'] ?? '') === 'bookmaker:bet9ja')>bookmaker:bet9ja</option>
            </select>
            <select name="success" class="select h-9 w-28 text-xs">
                <option value="">Any result</option>
                <option value="1" @selected(($filters['success'] ?? '') === '1')>Success</option>
                <option value="0" @selected(($filters['success'] ?? '') === '0')>Failure</option>
            </select>
            <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
        </form>
    </div>

    <div class="table-shell mt-5 overflow-x-auto">
        <table class="w-full min-w-[880px] text-left text-xs">
            <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                <tr>
                    <th class="px-5 py-3 font-semibold">Time</th>
                    <th class="px-3 py-3 font-semibold">Provider</th>
                    <th class="px-3 py-3 font-semibold">Endpoint</th>
                    <th class="px-3 py-3 text-center font-semibold">Status</th>
                    <th class="px-3 py-3 text-right font-semibold">Duration</th>
                    <th class="px-5 py-3 font-semibold">Error</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.05]">
                @forelse ($logs as $log)
                    <tr class="transition hover:bg-white/[0.02]">
                        <td class="px-5 py-3 text-slate-400">{{ $log->created_at?->format('d M Y, H:i:s') }}</td>
                        <td class="px-3 py-3"><span class="badge border-white/10 bg-white/[0.04] text-slate-300 ring-white/10">{{ $log->provider }}</span></td>
                        <td class="px-3 py-3 font-mono text-[10px] text-slate-300">{{ $log->method }} {{ $log->endpoint }}</td>
                        <td class="px-3 py-3 text-center"><span class="badge {{ $log->success ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-rose-400/20 bg-rose-400/10 text-rose-300 ring-rose-400/20' }}">{{ $log->status_code ?? 'ERR' }}</span></td>
                        <td class="px-3 py-3 text-right font-mono text-slate-400">{{ $log->duration_ms }}ms</td>
                        <td class="px-5 py-3 text-[10px] text-rose-300/80">{{ \Illuminate\Support\Str::limit($log->error, 80) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500">No log entries.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>

    <div class="surface mt-5 overflow-hidden">
        <div class="border-b border-white/[0.07] p-5">
            <h3 class="font-display text-[16px] font-bold text-white">Application log (latest 120 lines)</h3>
            <p class="mt-0.5 text-[10px] text-slate-500">storage/logs/laravel.log</p>
        </div>
        <pre class="max-h-[420px] overflow-auto bg-ink-950/70 p-4 font-mono text-[10px] leading-relaxed text-slate-400">{{ $applicationLog === [] ? 'No application log entries.' : implode("\n", $applicationLog) }}</pre>
    </div>
@endsection
