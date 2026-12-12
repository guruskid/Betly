@php
    $user = auth()->user();
@endphp

<div data-stadium-community>
    @forelse ($crowd as $market)
        <section class="stadium-crowd-market">
            <div class="stadium-crowd-head">
                <h4>{{ $market['market_name'] }}</h4>
                <span>{{ $market['total'] }} {{ \Illuminate\Support\Str::plural('pick', $market['total']) }}</span>
            </div>

            <div class="stadium-crowd-options">
                @foreach ($market['outcomes'] as $outcome)
                    @php $isMine = $market['mine'] === $outcome['code']; @endphp

                    @if ($user && $fixture->isPredictionOpen())
                        <button
                            type="button"
                            class="stadium-crowd-option {{ $isMine ? 'is-mine' : '' }}"
                            data-pick-url="{{ route('stadium.picks.store', $fixture) }}"
                            data-market-id="{{ $market['market_id'] }}"
                            data-outcome="{{ $outcome['code'] }}"
                            aria-pressed="{{ $isMine ? 'true' : 'false' }}"
                        >
                            <span class="stadium-crowd-label">{{ $outcome['label'] }}</span>
                            <span class="stadium-crowd-values">
                                <b>{{ number_format($outcome['share'], 1) }}%</b>
                                <i>model {{ number_format($outcome['model'], 1) }}%</i>
                            </span>
                            <span class="stadium-crowd-track" aria-hidden="true">
                                <span class="stadium-crowd-fill" style="width: {{ min(100, $outcome['share']) }}%"></span>
                                <i class="stadium-crowd-marker" style="left: {{ min(100, $outcome['model']) }}%"></i>
                            </span>
                        </button>
                    @else
                        <div class="stadium-crowd-option {{ $isMine ? 'is-mine' : '' }}">
                            <span class="stadium-crowd-label">{{ $outcome['label'] }}</span>
                            <span class="stadium-crowd-values">
                                <b>{{ number_format($outcome['share'], 1) }}%</b>
                                <i>model {{ number_format($outcome['model'], 1) }}%</i>
                            </span>
                            <span class="stadium-crowd-track" aria-hidden="true">
                                <span class="stadium-crowd-fill" style="width: {{ min(100, $outcome['share']) }}%"></span>
                                <i class="stadium-crowd-marker" style="left: {{ min(100, $outcome['model']) }}%"></i>
                            </span>
                        </div>
                    @endif
                @endforeach
            </div>

            @if ($market['agreement'] === true)
                <p class="stadium-crowd-read">Crowd and model agree on <b>{{ $market['model_top_label'] }}</b>.</p>
            @elseif ($market['agreement'] === false)
                <p class="stadium-crowd-read">
                    Crowd backs <b>{{ $market['crowd_top_label'] }}</b> at {{ number_format((float) $market['crowd_top_share'], 1) }}%,
                    the model backs <b>{{ $market['model_top_label'] }}</b> at {{ number_format((float) $market['model_top_probability'], 1) }}%.
                </p>
            @else
                <p class="stadium-crowd-read">No picks yet. Set the first number.</p>
            @endif
        </section>
    @empty
        <p class="stadium-empty">Crowd picks open once the model has markets for this match.</p>
    @endforelse

    @guest
        <p class="stadium-hint"><a href="{{ route('login') }}">Sign in</a> to add your pick.</p>
    @endguest
</div>
