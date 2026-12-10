@extends('layouts.dashboard')

@section('title', 'Notifications')

@section('dashboard')
    @php
        $typeMeta = [
            'prediction_published' => ['New prediction', 'sparkles', 'border-electric-400/20 bg-electric-400/10 text-electric-300'],
            'prediction_settled' => ['Prediction settled', 'check-circle-2', 'border-emerald-400/20 bg-emerald-400/10 text-emerald-300'],
            'daily_prediction_digest' => ['Daily digest', 'mail', 'border-sky-400/20 bg-sky-400/10 text-sky-300'],
        ];
        $grouped = $notifications->getCollection()->groupBy(function ($notification) {
            if ($notification->created_at->isToday()) {
                return 'Today';
            }
            if ($notification->created_at->isYesterday()) {
                return 'Yesterday';
            }
            return $notification->created_at->format('D j M Y');
        });
    @endphp

    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="kicker">Inbox</p>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="font-display text-xl font-bold text-white">Notifications</h1>
                @if ($unreadCount > 0)
                    <span class="rounded-full bg-electric-400/15 px-2.5 py-1 font-mono text-[9px] font-bold uppercase tracking-[0.08em] text-electric-300">{{ $unreadCount }} unread</span>
                @else
                    <span class="rounded-full bg-white/[0.04] px-2.5 py-1 font-mono text-[9px] font-bold uppercase tracking-[0.08em] text-slate-500">All caught up</span>
                @endif
            </div>
            <p class="mt-1 text-xs text-slate-500">Model picks, settlements and your daily digest in one place.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('notification-preferences.edit') }}" class="btn-ghost btn-sm text-slate-400"><i data-lucide="settings" class="h-3.5 w-3.5"></i> Preferences</a>
            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn-secondary btn-sm"><i data-lucide="check" class="h-3.5 w-3.5"></i> Mark all read</button>
                </form>
            @endif
            @if ($readCount > 0)
                <form method="POST" action="{{ route('notifications.destroy-read') }}" onsubmit="return confirm('Clear every read notification?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn-ghost btn-sm text-slate-400"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i> Clear read</button>
                </form>
            @endif
        </div>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-3">
        @foreach ([
            ['Unread', $unreadCount, 'bell', 'text-electric-300', 'bg-electric-400/10'],
            ['Read', $readCount, 'check-circle-2', 'text-emerald-300', 'bg-emerald-400/10'],
            ['Total', $totalCount, 'scroll-text', 'text-slate-300', 'bg-white/[0.04]'],
        ] as [$label, $value, $icon, $tone, $background])
            <div class="surface flex items-center gap-3 p-4">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg {{ $background }} {{ $tone }}"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $label }}</p>
                    <p class="mt-1 font-display text-xl font-bold text-white">{{ number_format($value) }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4 flex flex-col gap-3 rounded-xl border border-white/[0.07] bg-white/[0.02] p-2 sm:flex-row sm:items-center sm:justify-between">
        <nav class="flex gap-1 overflow-x-auto" aria-label="Notification filters">
            @foreach (['all' => ['All', $totalCount], 'unread' => ['Unread', $unreadCount], 'read' => ['Read', $readCount]] as $value => [$label, $count])
                <a href="{{ route('notifications.index', array_filter(['status' => $value, 'type' => $type])) }}"
                   class="inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold transition {{ $status === $value ? 'bg-electric-400/10 text-electric-300 ring-1 ring-inset ring-electric-400/20' : 'text-slate-400 hover:bg-white/[0.05] hover:text-white' }}">
                    {{ $label }} <span class="font-mono text-[9px] opacity-70">{{ $count }}</span>
                </a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('notifications.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <select name="type" class="select h-9 w-48 text-xs" onchange="this.form.submit()">
                <option value="">All notification types</option>
                @foreach ($types as $notificationType)
                    <option value="{{ $notificationType }}" @selected($type === $notificationType)>
                        {{ $typeMeta[$notificationType][0] ?? ucfirst(str_replace('_', ' ', $notificationType)) }}
                    </option>
                @endforeach
            </select>
        </form>
    </div>

    @if ($notifications->isEmpty())
        <div class="surface mt-4 p-10 text-center">
            <i data-lucide="bell" class="mx-auto h-6 w-6 text-slate-600"></i>
            <p class="mt-3 text-sm font-semibold text-slate-300">
                {{ $status === 'unread' ? 'You have read everything.' : ($status === 'read' ? 'No read notifications yet.' : 'No notifications yet.') }}
            </p>
            <p class="mt-1 text-[11px] text-slate-500">Save picks and follow fixtures to start receiving updates.</p>
            <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm mt-4">Browse predictions</a>
        </div>
    @else
        <div class="mt-5 space-y-6">
            @foreach ($grouped as $group => $items)
                <section>
                    <div class="flex items-center gap-3">
                        <h2 class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $group }}</h2>
                        <span class="h-px flex-1 bg-white/[0.06]"></span>
                        <span class="text-[9px] text-slate-600">{{ $items->count() }} {{ Str::plural('notification', $items->count()) }}</span>
                    </div>

                    <div class="mt-3 space-y-2.5">
                        @foreach ($items as $notification)
                            @php
                                $payload = $notification->data;
                                $notificationType = (string) data_get($payload, 'type', 'update');
                                [$typeLabel, $typeIcon, $typeTone] = $typeMeta[$notificationType] ?? [ucfirst(str_replace('_', ' ', $notificationType)), 'bell', 'border-white/10 bg-white/[0.04] text-slate-300'];
                                $isDigest = $notificationType === 'daily_prediction_digest';
                                $title = $isDigest
                                    ? data_get($payload, 'count', 0).' recommended picks'
                                    : (data_get($payload, 'fixture') ?? $typeLabel);
                            @endphp
                            <article class="surface flex gap-3 p-4 transition hover:border-electric-400/20 {{ $notification->read_at ? 'opacity-70' : '' }}">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border {{ $typeTone }}"><i data-lucide="{{ $typeIcon }}" class="h-4 w-4"></i></span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="truncate text-xs font-semibold text-white">{{ $title }}</p>
                                        <span class="badge border-white/10 bg-white/[0.04] text-slate-400">{{ $typeLabel }}</span>
                                        @if (! $notification->read_at)
                                            <span class="h-1.5 w-1.5 rounded-full bg-electric-400" title="Unread"></span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-[11px] leading-relaxed text-slate-400">
                                        @if ($isDigest)
                                            Your daily digest is ready. Review the strongest picks for today.
                                        @else
                                            {{ data_get($payload, 'league') }}
                                            @if (data_get($payload, 'market')) · {{ data_get($payload, 'market') }} @endif
                                            @if (data_get($payload, 'outcome')): {{ data_get($payload, 'outcome') }} @endif
                                        @endif
                                    </p>
                                    <div class="mt-2 flex flex-wrap items-center gap-2 text-[10px] text-slate-600">
                                        <span>{{ $notification->created_at->diffForHumans() }}</span>
                                        @if (data_get($payload, 'probability'))
                                            <span class="font-mono text-electric-300">{{ number_format((float) data_get($payload, 'probability'), 1) }}%</span>
                                        @endif
                                        @if (data_get($payload, 'status'))
                                            <span class="badge border-white/10 bg-white/[0.04] text-slate-400">{{ ucfirst((string) data_get($payload, 'status')) }}</span>
                                        @endif
                                        @if (data_get($payload, 'confidence'))
                                            <span class="badge border-white/10 bg-white/[0.04] text-slate-400">{{ ucfirst((string) data_get($payload, 'confidence')) }} confidence</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1.5 sm:flex-row sm:items-start">
                                    @if (data_get($payload, 'url'))
                                        <a href="{{ data_get($payload, 'url') }}" class="btn-secondary btn-sm">Open</a>
                                    @endif
                                    @if (! $notification->read_at)
                                        <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="icon-btn h-8 w-8" aria-label="Mark notification read" title="Mark read"><i data-lucide="check" class="h-3.5 w-3.5"></i></button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('notifications.destroy', $notification->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" aria-label="Delete notification" title="Delete"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                    </form>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="mt-5">{{ $notifications->links() }}</div>
    @endif
@endsection
