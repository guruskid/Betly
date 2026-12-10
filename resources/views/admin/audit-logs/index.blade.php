@extends('layouts.admin')

@section('title', 'Audit log')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Administrative audit log</h2>
            <p class="mt-1 text-xs text-slate-500">Every sensitive platform action with actor, request identity and before/after state.</p>
        </div>
        <a href="{{ route('admin.audit-logs.export', request()->query()) }}" class="btn-secondary btn-sm">
            <i data-lucide="download" class="h-3.5 w-3.5"></i> Export CSV
        </a>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Total entries', number_format($stats['total']), 'scroll-text'],
            ['Today', number_format($stats['today']), 'calendar-days'],
            ['Actors', number_format($stats['actors']), 'users'],
            ['Action types', number_format($stats['actions']), 'list-checks'],
        ] as [$label, $value, $icon])
            <div class="surface flex items-center gap-3 p-4">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-electric-400/10 text-electric-300"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $label }}</p>
                    <p class="mt-1 font-display text-xl font-bold text-white">{{ $value }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="surface mt-4 p-4">
        <div class="grid gap-3 lg:grid-cols-12">
            <div class="lg:col-span-3">
                <label class="label" for="audit_q">Search</label>
                <input id="audit_q" name="q" class="input h-9 text-xs" value="{{ $filters['q'] ?? '' }}" placeholder="Action, IP or user agent">
            </div>
            <div class="lg:col-span-2">
                <label class="label" for="audit_user">Actor</label>
                <select id="audit_user" name="user" class="select h-9 text-xs">
                    <option value="">All actors</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) ($filters['user'] ?? '') === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="label" for="audit_action">Action</label>
                <select id="audit_action" name="action" class="select h-9 text-xs">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $action }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="label" for="audit_resource">Resource</label>
                <select id="audit_resource" name="resource" class="select h-9 text-xs">
                    <option value="">All resources</option>
                    @foreach ($resources as $type => $label)
                        <option value="{{ $type }}" @selected(($filters['resource'] ?? '') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-1">
                <label class="label" for="audit_from">From</label>
                <input id="audit_from" type="date" name="from" class="input h-9 text-xs" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div class="lg:col-span-1">
                <label class="label" for="audit_to">To</label>
                <input id="audit_to" type="date" name="to" class="input h-9 text-xs" value="{{ $filters['to'] ?? '' }}">
            </div>
            <div class="flex items-end gap-2 lg:col-span-1">
                <button class="btn-primary btn-sm h-9 w-full">Filter</button>
            </div>
        </div>
        @if (array_filter($filters))
            <a href="{{ route('admin.audit-logs.index') }}" class="mt-3 inline-flex items-center gap-1 text-[10px] font-semibold text-slate-500 hover:text-slate-300">
                <i data-lucide="x" class="h-3 w-3"></i> Reset filters
            </a>
        @endif
    </form>

    <div class="mt-5 space-y-3">
        @forelse ($logs as $log)
            <details class="surface overflow-hidden">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-mono text-[11px] font-semibold text-white">{{ $log->action }}</p>
                            @if (str_starts_with((string) $log->action, 'auth.'))
                                <span class="badge border-sky-400/20 bg-sky-400/10 text-sky-300 ring-sky-400/25">Security</span>
                            @endif
                        </div>
                        <p class="mt-1 truncate text-[10px] text-slate-500">
                            {{ $log->user?->name ?? 'System' }}
                            @if ($log->user?->email) · {{ $log->user->email }} @endif
                            · {{ class_basename($log->auditable_type ?? 'record') }} #{{ $log->auditable_id ?? '—' }}
                            · {{ $log->ip_address ?? 'no IP' }}
                        </p>
                    </div>
                    <time class="shrink-0 text-[10px] text-slate-500">{{ $log->created_at->format('d M Y, H:i:s') }}</time>
                </summary>
                <div class="border-t border-white/[0.06] p-5">
                    <div class="mb-4 grid gap-3 text-[10px] sm:grid-cols-2 xl:grid-cols-4">
                        <div class="rounded-lg border border-white/[0.06] bg-white/[0.02] p-3">
                            <p class="uppercase tracking-[0.12em] text-slate-600">Actor</p>
                            <p class="mt-1 font-semibold text-slate-300">{{ $log->user?->name ?? 'System' }}</p>
                        </div>
                        <div class="rounded-lg border border-white/[0.06] bg-white/[0.02] p-3">
                            <p class="uppercase tracking-[0.12em] text-slate-600">Resource</p>
                            <p class="mt-1 font-semibold text-slate-300">{{ class_basename($log->auditable_type ?? '—') }} #{{ $log->auditable_id ?? '—' }}</p>
                        </div>
                        <div class="rounded-lg border border-white/[0.06] bg-white/[0.02] p-3">
                            <p class="uppercase tracking-[0.12em] text-slate-600">IP address</p>
                            <p class="mt-1 font-mono font-semibold text-slate-300">{{ $log->ip_address ?? 'Unknown' }}</p>
                        </div>
                        <div class="rounded-lg border border-white/[0.06] bg-white/[0.02] p-3">
                            <p class="uppercase tracking-[0.12em] text-slate-600">Logged</p>
                            <p class="mt-1 font-semibold text-slate-300">{{ $log->created_at->diffForHumans() }}</p>
                        </div>
                    </div>
                    <p class="mb-4 break-words text-[10px] leading-relaxed text-slate-500">
                        <span class="font-semibold uppercase tracking-[0.12em] text-slate-600">User agent:</span>
                        {{ $log->user_agent ?: 'Not captured' }}
                    </p>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div>
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Before</p>
                            <pre class="mt-2 max-h-72 overflow-auto rounded-lg bg-ink-950 p-3 text-[10px] text-slate-400">{{ $log->before ? json_encode($log->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : 'null' }}</pre>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">After</p>
                            <pre class="mt-2 max-h-72 overflow-auto rounded-lg bg-ink-950 p-3 text-[10px] text-slate-400">{{ $log->after ? json_encode($log->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : 'null' }}</pre>
                        </div>
                    </div>
                </div>
            </details>
        @empty
            <div class="surface p-10 text-center">
                <i data-lucide="shield-check" class="mx-auto h-5 w-5 text-slate-600"></i>
                <p class="mt-2 text-xs text-slate-500">No audit entries match these filters.</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
@endsection
