@php
    $user = auth()->user();
@endphp

<div data-stadium-community>
    @forelse ($community as $market)
        <section class="stadium-community-group">
            <div class="stadium-community-head">
                <h4>{{ $market['market_name'] }}</h4>
                <span>{{ $market['total'] }} {{ \Illuminate\Support\Str::plural('pick', $market['total']) }}</span>
            </div>

            <div class="stadium-community-options">
                @foreach ($market['outcomes'] as $outcome)
                    @php $isMine = $market['mine'] === $outcome['code']; @endphp

                    @if ($user && $fixture->isPredictionOpen())
                        <button
                            type="button"
                            class="stadium-community-option {{ $isMine ? 'is-mine' : '' }}"
                            data-pick-url="{{ route('stadium.picks.store', $fixture) }}"
                            data-market-id="{{ $market['market_id'] }}"
                            data-outcome="{{ $outcome['code'] }}"
                            aria-pressed="{{ $isMine ? 'true' : 'false' }}"
                        >
                            <span class="stadium-community-label">
                                <span>{{ $outcome['label'] }}</span>
                                <span class="stadium-community-values">
                                    <b>{{ number_format($outcome['share'], 1) }}%</b>
                                    <i>model {{ number_format($outcome['model'], 1) }}%</i>
                                </span>
                            </span>
                            <span class="stadium-share-bar" aria-hidden="true">
                                <span class="stadium-share-fill" style="width: {{ min(100, $outcome['share']) }}%"></span>
                            </span>
                        </button>
                    @else
                        <div class="stadium-community-option {{ $isMine ? 'is-mine' : '' }}">
                            <span class="stadium-community-label">
                                <span>{{ $outcome['label'] }}</span>
                                <span class="stadium-community-values">
                                    <b>{{ number_format($outcome['share'], 1) }}%</b>
                                    <i>model {{ number_format($outcome['model'], 1) }}%</i>
                                </span>
                            </span>
                            <span class="stadium-share-bar" aria-hidden="true">
                                <span class="stadium-share-fill" style="width: {{ min(100, $outcome['share']) }}%"></span>
                            </span>
                        </div>
                    @endif
                @endforeach
            </div>
        </section>
    @empty
        <p class="stadium-empty">Community picks appear once the model has markets for this match.</p>
    @endforelse

    @guest
        <p class="stadium-hint"><a href="{{ route('login') }}">Sign in</a> to add your pick and see how the crowd splits.</p>
    @endguest
</div>
