@extends('layouts.dashboard')

@section('title', 'Notifications')

@section('dashboard')
    @php
        $typeMeta = [
            'prediction_published' => ['New prediction', 'sparkles', 'text-electric-300'],
            'prediction_settled' => ['Prediction settled', 'check-circle-2', 'text-emerald-300'],
            'daily_prediction_digest' => ['Daily digest', 'mail', 'text-sky-300'],
        ];
    @endphp

    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="kicker">Inbox</p>
            <h1 class="mt-2 font-display text-xl font-bold text-white">Notifications</h1>
            <p class="mt-1 text-xs text-slate-500">{{ $unreadCount }} unread · {{ $totalCount }} total</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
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

    <div class="mt-5 flex flex-col gap-3 rounded-xl border border-white/[0.07] bg-white/[0.02] p-2 sm:flex-row sm:items-center sm:justify-between">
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
            <select name="type" class="select h-9 w-44 text-xs" onchange="this.form.submit()">
                <option value="">All notification types</option>
                @foreach ($types as $notificationType)
                    <option value="{{ $notificationType }}" @selected($type === $notificationType)>
                        {{ $typeMeta[$notificationType][0] ?? ucfirst(str_replace('_', ' ', $notificationType)) }}
                    </option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="surface mt-4 divide-y divide-white/[0.06] overflow-hidden">
        @forelse ($notifications as $notification)
            @php
                $payload = $notification->data;
                $notificationType = (string) data_get($payload, 'type', 'update');
                [$typeLabel, $typeIcon, $typeColor] = $typeMeta[$notificationType] ?? [ucfirst(str_replace('_', ' ', $notificationType)), 'bell', 'text-slate-300'];
                $isDigest = $notificationType === 'daily_prediction_digest';
            @endphp
            <article class="flex gap-4 p-4 transition hover:bg-white/[0.02] {{ $notification->read_at ? 'opacity-75' : '' }}">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-white/[0.07] bg-white/[0.03] {{ $typeColor }}">
                    <i data-lucide="{{ $typeIcon }}" class="h-4 w-4"></i>
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-xs font-semibold text-white">
                            {{ $isDigest ? data_get($payload, 'count', 0).' recommended picks' : (data_get($payload, 'fixture') ?? $typeLabel) }}
                        </p>
                        @if (! $notification->read_at)
                            <span class="h-1.5 w-1.5 rounded-full bg-electric-400" title="Unread"></span>
                        @endif
                    </div>
                    <p class="mt-1 text-[11px] leading-relaxed text-slate-400">
                        @if ($isDigest)
                            Your daily digest is ready. Open the predictions desk to review the strongest picks.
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
                <div class="flex shrink-0 flex-col items-end gap-2 sm:flex-row sm:items-start">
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
        @empty
            <div class="p-10 text-center">
                <i data-lucide="bell" class="mx-auto h-5 w-5 text-slate-600"></i>
                <p class="mt-2 text-xs text-slate-500">
                    {{ $status === 'unread' ? 'You have read everything.' : ($status === 'read' ? 'No read notifications yet.' : 'No notifications yet.') }}
                </p>
                <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm mt-4">Browse predictions</a>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $notifications->links() }}</div>
@endsection
