@props(['fixture'])

@php
    $pick = $fixture->bestPrediction();
    $minute = $fixture->minute !== null ? (int) $fixture->minute : null;
    $isHalfTime = $fixture->status === \App\Enums\FixtureStatus::Halftime;
    $elapsed = $isHalfTime ? 45 : min(90, max(0, $minute ?? 0));
    $progress = (int) round($elapsed / 90 * 100);
    $homeScore = $fixture->home_score ?? 0;
    $awayScore = $fixture->away_score ?? 0;
    $homeLeads = $homeScore > $awayScore;
    $awayLeads = $awayScore > $homeScore;
    $halfTimeScore = $fixture->ht_home_score !== null && $fixture->ht_away_score !== null
        ? $fixture->ht_home_score.' - '.$fixture->ht_away_score
        : null;
    $confidence = $pick?->confidence;
    $confidenceDot = match ($confidence) {
        \App\Enums\PredictionConfidence::High => 'bg-emerald-400',
        \App\Enums\PredictionConfidence::Medium => 'bg-amber-400',
        default => 'bg-slate-500',
    };
@endphp

<article {{ $attributes->merge(['class' => 'surface surface-hover flex h-full flex-col']) }}>
    <header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 border-b border-[#e8ece7] bg-[#fafcf9] px-4 py-2.5">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <x-sport-badge :sport="$fixture->sport" />
            @if ($fixture->is_demo)
                <span class="inline-flex items-center rounded-full border border-[#e8dcc1] bg-[#fbf6e8] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.08em] text-[#8a6b2a]" data-demo-badge>Demo</span>
            @endif
            @if ($fixture->league->logo_url)
                <img src="{{ $fixture->league->logo_url }}" alt="" class="h-4 w-4 shrink-0 rounded-[2px] object-contain opacity-80" loading="lazy">
            @endif
            <p class="truncate text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-500">{{ $fixture->league->short_name ?: $fixture->league->name }}</p>
            <span class="h-3 w-px shrink-0 bg-[#e2e6e0]"></span>
            <p class="truncate text-[9px] text-slate-500">{{ $fixture->venue ?: $fixture->league->country }}</p>
        </div>
        <p class="shrink-0 text-[10px] font-bold tabular text-rose-400">
            @include('partials.fixture-clock', ['fixture' => $fixture])
        </p>
    </header>

    <div class="flex flex-1 flex-col justify-center px-4 py-3.5">
        <div class="flex items-center justify-between gap-3 py-1">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-team-crest :team="$fixture->homeTeam" size="sm" />
                <div class="min-w-0">
                    <p class="truncate text-[13px] font-semibold {{ $homeLeads ? 'text-slate-100' : 'text-slate-300' }}">{{ $fixture->homeTeam->name }}</p>
                    <p class="mt-0.5 text-[8px] font-semibold uppercase tracking-[0.1em] text-slate-500">Home</p>
                </div>
            </div>
            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-md font-display text-[16px] font-bold tabular {{ $homeLeads ? 'bg-[#edf7f0] text-[#1d7047]' : 'bg-[#f4f5f1] text-slate-400' }}">{{ $homeScore }}</span>
        </div>

        <div class="my-1 border-t border-dashed border-[#e8ece7]"></div>

        <div class="flex items-center justify-between gap-3 py-1">
            <div class="flex min-w-0 items-center gap-2.5">
                <x-team-crest :team="$fixture->awayTeam" size="sm" />
                <div class="min-w-0">
                    <p class="truncate text-[13px] font-semibold {{ $awayLeads ? 'text-slate-100' : 'text-slate-300' }}">{{ $fixture->awayTeam->name }}</p>
                    <p class="mt-0.5 text-[8px] font-semibold uppercase tracking-[0.1em] text-slate-500">Away</p>
                </div>
            </div>
            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-md font-display text-[16px] font-bold tabular {{ $awayLeads ? 'bg-[#edf7f0] text-[#1d7047]' : 'bg-[#f4f5f1] text-slate-400' }}">{{ $awayScore }}</span>
        </div>

        <div class="mt-3">
            <div class="flex items-center justify-between gap-2 text-[8px] font-semibold uppercase tracking-[0.1em] text-slate-500">
                <span class="flex items-center gap-1.5 text-rose-400">
                    <span class="h-1 w-1 rounded-full bg-rose-400"></span>
                    {{ $isHalfTime ? 'Half-time break' : ($minute !== null ? $minute."' played" : 'In play') }}
                </span>
                <span>{{ $halfTimeScore ? 'HT '.$halfTimeScore : 'Kick-off '.$fixture->kickoff_at->format('H:i') }}</span>
            </div>
            <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-[#edf0eb]">
                <div class="h-full rounded-full bg-rose-400" style="width: {{ $progress }}%"></div>
            </div>
        </div>
    </div>

    <footer class="border-t border-[#e8ece7] px-4 py-3">
        @if ($pick)
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-[8px] font-bold uppercase tracking-[0.12em] text-slate-500">Pre-match pick · {{ $pick->market->name }}</p>
                    <p class="mt-1 truncate text-[12px] font-semibold text-slate-100">{{ $pick->outcome_label }}</p>
                    <p class="mt-1 flex items-center gap-1.5 text-[9px] text-slate-500">
                        <span class="h-1 w-1 rounded-full {{ $confidenceDot }}"></span>
                        {{ $pick->confidence->label() }} confidence
                    </p>
                </div>
                <div class="shrink-0 text-right">
                    <p class="font-display text-[18px] font-bold tabular text-[#1d7047]">{{ number_format((float) $pick->probability, 1) }}<span class="text-[9px]">%</span></p>
                    <a href="{{ route('predictions.show', $fixture) }}" class="mt-1 inline-flex items-center gap-1 text-[9px] font-semibold text-[#1d7047] hover:underline">
                        Analysis <i data-lucide="arrow-up-right" class="h-2.5 w-2.5"></i>
                    </a>
                </div>
            </div>
            <x-probability-bar :probability="$pick->probability" :confidence="$pick->confidence" class="mt-2" :show-label="false" />
        @elseif ($fixture->has_premium_pick ?? false)
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-[8px] font-bold uppercase tracking-[0.12em] text-slate-500">Premium model</p>
                    <p class="mt-1 text-[11px] font-semibold text-[#1d7047]">Unlock Pro to see the pre-match pick</p>
                </div>
                <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 rounded-md border border-[#d9ded7] bg-[#f7f7f2] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]">
                    <i data-lucide="lock" class="h-2.5 w-2.5"></i> Pro
                </a>
            </div>
        @else
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-[8px] font-bold uppercase tracking-[0.12em] text-slate-500">Model</p>
                    <p class="mt-1 text-[11px] text-slate-500">No pre-match pick published</p>
                </div>
                <a href="{{ route('predictions.show', $fixture) }}" class="text-[9px] font-semibold text-[#1d7047] hover:underline">Analysis</a>
            </div>
        @endif
    </footer>
</article>
