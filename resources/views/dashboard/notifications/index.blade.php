@extends('layouts.dashboard')

@section('title', 'Notifications')

@section('dashboard')
    <div class="flex items-center justify-between gap-4">
        <div>
            <p class="kicker">Inbox</p>
            <h1 class="mt-2 font-display text-xl font-bold text-white">Notifications</h1>
            <p class="mt-1 text-xs text-slate-500">{{ $unreadCount }} unread</p>
        </div>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                @method('PATCH')
                <button class="btn-secondary btn-sm">Mark all read</button>
            </form>
        @endif
    </div>

    <div class="surface mt-5 divide-y divide-white/[0.06] overflow-hidden">
        @forelse ($notifications as $notification)
            @php($payload = $notification->data)
            <article class="notification-row flex gap-4 p-4 {{ $notification->read_at ? 'opacity-70' : '' }}">
                <span class="mt-1 h-2 w-2 shrink-0 rounded-full {{ $notification->read_at ? 'bg-slate-700' : 'bg-electric-400' }}"></span>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold text-white">
                        {{ $payload['fixture'] ?? 'Prediction update' }}
                    </p>
                    <p class="mt-1 text-[11px] text-slate-400">
                        {{ $payload['market'] ?? '' }}{{ isset($payload['outcome']) ? ': '.$payload['outcome'] : '' }}
                        {{ isset($payload['status']) ? ' · '.$payload['status'] : '' }}
                    </p>
                    <p class="mt-2 text-[10px] text-slate-600">{{ $notification->created_at->diffForHumans() }}</p>
                </div>
                <div class="notification-actions flex items-start gap-2">
                    @if (! empty($payload['url']))
                        <a href="{{ $payload['url'] }}" class="btn-secondary btn-sm">Open</a>
                    @endif
                    @if (! $notification->read_at)
                        <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                            @csrf
                            @method('PATCH')
                            <button class="icon-btn h-8 w-8" aria-label="Mark notification read"><i data-lucide="check" class="h-3.5 w-3.5"></i></button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('notifications.destroy', $notification->id) }}">
                        @csrf
                        @method('DELETE')
                        <button class="icon-btn h-8 w-8" aria-label="Delete notification"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                    </form>
                </div>
            </article>
        @empty
            <div class="p-10 text-center text-xs text-slate-500">No notifications yet.</div>
        @endforelse
    </div>

    <div class="mt-5">{{ $notifications->links() }}</div>
@endsection
