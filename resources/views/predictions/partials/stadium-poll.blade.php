@php
    $total = (int) ($poll['total'] ?? 0);
    $mine = $poll['mine'] ?? null;
    $open = (bool) ($poll['is_open'] ?? true);
    $voteUrl = route('stadium.polls.vote', $poll['id']);
@endphp

<div class="stadium-poll" data-stadium-poll="{{ $poll['id'] }}">
    <div class="stadium-poll-head">
        <h4>{{ $poll['question'] }}</h4>
        <span>{{ $total }} {{ \Illuminate\Support\Str::plural('vote', $total) }}</span>
    </div>

    <div class="stadium-poll-options">
        @foreach ($poll['options'] as $option)
            @php $isMine = (int) ($mine ?? 0) === (int) $option['id']; @endphp

            @auth
                <button
                    type="button"
                    class="stadium-poll-option {{ $isMine ? 'is-mine' : '' }}"
                    data-vote-url="{{ $voteUrl }}"
                    data-option-id="{{ $option['id'] }}"
                    @disabled(! $open)
                    aria-pressed="{{ $isMine ? 'true' : 'false' }}"
                >
                    <span class="stadium-poll-label">
                        <span>{{ $option['label'] }}</span>
                        <b>{{ number_format($option['share'], 1) }}%</b>
                    </span>
                    <span class="stadium-share-bar" aria-hidden="true">
                        <span class="stadium-share-fill" style="width: {{ min(100, $option['share']) }}%"></span>
                    </span>
                </button>
            @else
                <div class="stadium-poll-option {{ $isMine ? 'is-mine' : '' }}">
                    <span class="stadium-poll-label">
                        <span>{{ $option['label'] }}</span>
                        <b>{{ number_format($option['share'], 1) }}%</b>
                    </span>
                    <span class="stadium-share-bar" aria-hidden="true">
                        <span class="stadium-share-fill" style="width: {{ min(100, $option['share']) }}%"></span>
                    </span>
                </div>
            @endauth
        @endforeach
    </div>

    @if (! $open)
        <p class="stadium-hint">Voting closed at kick-off.</p>
    @endif
</div>
