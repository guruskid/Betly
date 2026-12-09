@extends('layouts.admin')

@section('title', 'Audit log')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Administrative audit log</h2>
            <p class="mt-1 text-xs text-slate-500">Mutable-platform actions with request identity and before/after state.</p>
        </div>
        <form method="GET" class="flex gap-2">
            <select name="action" class="select h-9 w-52 text-xs">
                <option value="">All actions</option>
                @foreach ($actions as $action)
                    <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $action }}</option>
                @endforeach
            </select>
            <button class="btn-secondary btn-sm h-9">Filter</button>
        </form>
    </div>

    <div class="mt-5 space-y-3">
        @forelse ($logs as $log)
            <details class="surface overflow-hidden">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4">
                    <div class="min-w-0">
                        <p class="font-mono text-[11px] font-semibold text-white">{{ $log->action }}</p>
                        <p class="mt-1 truncate text-[10px] text-slate-500">{{ $log->user?->name ?? 'System' }} · {{ class_basename($log->auditable_type ?? 'record') }} #{{ $log->auditable_id ?? '—' }} · {{ $log->ip_address ?? 'no IP' }}</p>
                    </div>
                    <time class="shrink-0 text-[10px] text-slate-500">{{ $log->created_at->format('d M Y, H:i:s') }}</time>
                </summary>
                <div class="grid gap-3 border-t border-white/[0.06] p-5 md:grid-cols-2">
                    <div><p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Before</p><pre class="mt-2 overflow-auto rounded-lg bg-ink-950 p-3 text-[10px] text-slate-400">{{ json_encode($log->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div>
                    <div><p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">After</p><pre class="mt-2 overflow-auto rounded-lg bg-ink-950 p-3 text-[10px] text-slate-400">{{ json_encode($log->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div>
                </div>
            </details>
        @empty
            <div class="surface p-10 text-center text-xs text-slate-500">No audit entries.</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
@endsection
