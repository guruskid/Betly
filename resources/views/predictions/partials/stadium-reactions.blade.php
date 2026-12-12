@php
    $counts = $reactions['counts'] ?? [];
    $recent = $reactions['recent'] ?? collect();
@endphp

<div data-stadium-reactions>
    @auth
        <div class="stadium-reactions-row">
            @foreach ($emojis as $emoji)
                <button
                    type="button"
                    class="stadium-emoji"
                    data-react-emoji="{{ $emoji }}"
                    data-react-url="{{ route('stadium.reactions.store', $fixture) }}"
                    aria-label="React with {{ $emoji }}"
                >
                    <span>{{ $emoji }}</span>
                    <span class="stadium-emoji-count">{{ (int) ($counts[$emoji] ?? 0) }}</span>
                </button>
            @endforeach
        </div>
    @else
        <div class="stadium-reactions-row">
            @foreach ($emojis as $emoji)
                <span class="stadium-emoji">
                    <span>{{ $emoji }}</span>
                    <span class="stadium-emoji-count">{{ (int) ($counts[$emoji] ?? 0) }}</span>
                </span>
            @endforeach
        </div>
        <p class="stadium-hint"><a href="{{ route('login') }}">Sign in</a> to react live.</p>
    @endauth

    <div class="stadium-reaction-stream">
        @forelse ($recent as $reaction)
            <div class="stadium-reaction">
                <span class="stadium-reaction-emoji">{{ $reaction->emoji }}</span>
                <span class="stadium-reaction-name">{{ $reaction->user?->name ?? 'A fan' }}</span>
                <span class="stadium-reaction-time">{{ $reaction->created_at->diffForHumans(short: true) }}</span>
            </div>
        @empty
            <p class="stadium-empty">No reactions yet. Set the tone.</p>
        @endforelse
    </div>
</div>
