@props(['fixture', 'prediction' => null, 'marketFilter' => null, 'compact' => false])

@php
    $displayPrediction = $prediction ?: $fixture->bestPrediction();

    if ($marketFilter && $fixture->relationLoaded('recommendedPredictions')) {
        $displayPrediction = $fixture->recommendedPredictions
            ->first(fn ($item) => $item->market?->code === $marketFilter) ?: $displayPrediction;
    }

    $kickoff = $fixture->kickoff_at;
    $dateLabel = $kickoff->isToday()
        ? 'Today '.$kickoff->format('H:i')
        : ($kickoff->isTomorrow() ? 'Tomorrow '.$kickoff->format('H:i') : $kickoff->format('D j M H:i'));
    $isOpen = $fixture->isPredictionOpen();
@endphp

<article class="surface surface-hover flex h-full flex-col">
    <div class="flex items-center justify-between gap-3 border-b border-white/[0.06] px-4 py-3">
        <div class="flex min-w-0 items-center gap-2">
            @if ($fixture->league->logo_url)
                <img src="{{ $fixture->league->logo_url }}" alt="" class="h-4 w-4 rounded-[2px] object-contain opacity-80" loading="lazy">
            @endif
            <p class="truncate text-[11px] font-medium text-slate-300"><a href="{{ route('leagues.show', $fixture->league) }}" class="hover:text-slate-100 hover:underline">{{ $fixture->league->name }}</a></p>
            <span class="text-slate-700">/</span>
            <p class="shrink-0 font-mono text-[9px] uppercase tracking-[0.08em] text-slate-500">{{ $dateLabel }}</p>
        </div>
        @if ($fixture->status->isLive())
            <span class="badge text-rose-300"><span class="h-1 w-1 rounded-full bg-rose-300"></span>Live {{ $fixture->minute ? $fixture->minute."'" : '' }}</span>
        @elseif ($fixture->status->isFinished())
            <span class="badge text-slate-500">Full time</span>
        @endif
    </div>

    <div class="flex flex-1 flex-col justify-center px-4 py-4">
        <div class="flex items-center justify-between gap-3 py-1.5">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-team-crest :team="$fixture->homeTeam" size="sm" />
                <a href="{{ route('teams.show', $fixture->homeTeam) }}" class="truncate text-[13px] font-medium text-slate-100 hover:text-white hover:underline">{{ $fixture->homeTeam->name }}</a>
            </div>
            @if ($fixture->scoreline())
                <span class="font-mono text-sm font-semibold tabular text-slate-100">{{ $fixture->home_score }}</span>
            @endif
        </div>
        <div class="my-1 border-t border-dashed border-white/[0.06]"></div>
        <div class="flex items-center justify-between gap-3 py-1.5">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-team-crest :team="$fixture->awayTeam" size="sm" />
                <a href="{{ route('teams.show', $fixture->awayTeam) }}" class="truncate text-[13px] font-medium text-slate-100 hover:text-white hover:underline">{{ $fixture->awayTeam->name }}</a>
            </div>
            @if ($fixture->scoreline())
                <span class="font-mono text-sm font-semibold tabular text-slate-100">{{ $fixture->away_score }}</span>
            @endif
        </div>
    </div>

    <div class="border-t border-white/[0.06] px-4 py-3.5">
        @if ($displayPrediction)
            <p class="flex items-center gap-1.5 truncate text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-500">
                <span class="truncate">Best pick · {{ $displayPrediction->market->name }}</span>
                <x-market-help :market="$displayPrediction->market" />
            </p>
            <div class="mt-1.5 flex items-end justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-[13px] font-semibold text-slate-100">{{ $displayPrediction->outcome_label }}</p>
                    <p class="mt-0.5 flex items-center gap-1.5 text-[10px] font-medium text-slate-500">
                        <span class="h-1 w-1 rounded-full {{ $displayPrediction->confidence === \App\Enums\PredictionConfidence::High ? 'bg-electric-400' : ($displayPrediction->confidence === \App\Enums\PredictionConfidence::Medium ? 'bg-amber-400' : 'bg-slate-500') }}"></span>
                        {{ $displayPrediction->confidence->label() }} confidence
                    </p>
                </div>
                <p class="shrink-0 font-mono text-lg font-semibold tabular tracking-tight text-slate-100">{{ number_format((float) $displayPrediction->probability, 1) }}<span class="text-[10px] text-slate-500">%</span></p>
            </div>
            <x-probability-bar :probability="$displayPrediction->probability" :confidence="$displayPrediction->confidence" class="mt-2.5" :show-label="false" />
            @if ($displayPrediction->odds !== null)
                <p class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[9px] text-slate-500">
                    <span>Best odds <span class="font-mono font-semibold text-slate-300" title="Best bookmaker odds">{{ number_format((float) $displayPrediction->odds, 2) }}</span></span>
                    @if ($displayPrediction->value_edge !== null)
                        <span class="{{ (float) $displayPrediction->value_edge > 0 ? 'font-semibold text-[#1d7047]' : 'text-slate-500' }}" title="Model probability minus bookmaker implied probability">
                            {{ (float) $displayPrediction->value_edge > 0 ? '+' : '' }}{{ number_format((float) $displayPrediction->value_edge, 1) }}% edge
                        </span>
                    @endif
                </p>
            @endif
        @else
            <div class="flex items-center justify-between gap-3 py-1">
                <div>
                    <p class="font-mono text-[9px] uppercase tracking-[0.11em] text-slate-600">Model</p>
                    <p class="mt-1 text-xs text-slate-400">Analysis pending</p>
                </div>
                <i data-lucide="clock" class="h-4 w-4 text-slate-600"></i>
            </div>
        @endif
    </div>

    <div class="flex items-center justify-between border-t border-white/[0.06] px-4 py-2.5">
        <a href="{{ route('predictions.show', $fixture) }}" class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-400 transition hover:text-slate-100">
            View analysis <i data-lucide="arrow-up-right" class="h-3 w-3"></i>
        </a>
        @if ($displayPrediction && $isOpen)
            <form method="POST" action="{{ route('builder.add', $displayPrediction) }}">
                @csrf
                <button type="submit" class="text-slate-600 transition hover:text-electric-300" title="Add prediction to builder" aria-label="Add {{ $displayPrediction->outcome_label }} to builder">
                    <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                </button>
            </form>
        @endif
    </div>
</article>
