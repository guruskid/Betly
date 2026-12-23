@extends('layouts.app')

@section('title', 'Live Football Scores & Pre-Match Predictions | Betly')
@section('description', 'Follow live football scores by team or league, check the current clock and open the pre-match model analysis for every match in play.')

@include('partials.meta')

@php
    $liveFixtures = $fixtures->getCollection();
    $grouped = $liveFixtures->groupBy('league_id')->sortByDesc(fn ($group) => $group->count());
    $matchCount = (int) ($summary->matches ?? $fixtures->total());
    $goalCount = (int) ($summary->goals ?? 0);
    $leagueCount = (int) ($summary->leagues ?? $grouped->count());
    $halfTimeCount = (int) ($summary->halftime ?? 0);
@endphp

@section('content')
    <div class="shell py-5">
        <div class="flex flex-wrap items-end justify-between gap-4 brand-band rounded-xl px-5 py-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">
                    <span class="flex items-center gap-1.5 text-rose-300"><span class="h-1.5 w-1.5 rounded-full bg-rose-400"></span> In play</span>
                    <span class="h-3 w-px bg-white/15"></span>
                    <span>{{ number_format($matchCount) }} live {{ \Illuminate\Support\Str::plural('match', $matchCount) }}</span>
                    <span class="h-3 w-px bg-white/15"></span>
                    <span>Updated {{ now()->format('H:i') }}</span>
                </div>
                <h1 class="mt-1 font-display text-[26px] font-bold tracking-[-0.03em] text-[#f7f5ee]">Live scores</h1>
                <p class="mt-1 max-w-xl text-[11px] leading-relaxed text-[#9ebbaa]">Every match that has kicked off, grouped by league. Follow the live clock, the current score and the pre-match call the model made before kick-off.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('live.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-rose-400/30 px-3 py-1.5 text-[10px] font-semibold text-rose-200 hover:bg-rose-500/10">
                    <i data-lucide="refresh-cw" class="h-3 w-3"></i> Refresh scores
                </a>
                <a href="{{ route('predictions.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-white/20 px-3 py-1.5 text-[10px] font-semibold text-[#d7e8dc] hover:bg-white/10">
                    <i data-lucide="arrow-left" class="h-3 w-3"></i> Upcoming predictions
                </a>
            </div>
        </div>

        {{-- Snapshot of what is happening right now --}}
        <div class="mt-3 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
            <x-stat-card label="Matches in play" :value="number_format($matchCount)" icon="activity" tone="rose" :note="number_format($grouped->count()).' '.\Illuminate\Support\Str::plural('league', $grouped->count()).' on this page'" />
            <x-stat-card label="Goals in play" :value="number_format($goalCount)" icon="target" tone="electric" note="Across every match currently live" />
            <x-stat-card label="At half-time" :value="number_format($halfTimeCount)" icon="gauge" tone="amber" note="Second half about to resume" />
            <x-stat-card label="Leagues live" :value="number_format($leagueCount)" icon="trophy" tone="sky" note="Competitions with a match in play" />
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('live.index') }}" data-ajax="true" class="surface mt-3 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-12">
            <div class="lg:col-span-4">
                <label class="label" for="q">Search live matches</label>
                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-500"></i>
                    <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search a live team, league or venue" class="input h-9 pl-9 text-xs">
                </div>
            </div>
            <div class="lg:col-span-2">
                <label class="label" for="league">League</label>
                <select id="league" name="league" class="select h-9 text-xs">
                    <option value="">All live leagues</option>
                    @foreach ($leagues as $league)
                        <option value="{{ $league->id }}" @selected((string) ($filters['league'] ?? '') === (string) $league->id)>{{ $league->filterLabel() }} ({{ $league->matches_count }})</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-1.5 lg:col-span-1">
                <button type="submit" class="btn-primary h-9 flex-1 px-2" aria-label="Apply filters"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
                @if (array_filter($filters))
                    <a href="{{ route('live.index') }}" class="grid h-9 w-9 place-items-center rounded-lg border border-[#dedacf] text-slate-500 hover:border-[#c9c4b7] hover:text-slate-200" aria-label="Clear filters"><i data-lucide="x" class="h-3.5 w-3.5"></i></a>
                @endif
            </div>
            <div class="hidden items-center justify-end gap-1.5 pb-2 text-[9px] text-slate-500 lg:col-span-4 lg:flex">
                <i data-lucide="refresh-cw" class="h-3 w-3"></i>
                Auto-refreshes every 60 seconds · ordered by kick-off
            </div>
        </form>

        {{-- Live feed, grouped by competition --}}
        @if ($liveFixtures->isNotEmpty())
            <div class="mt-4 flex items-center justify-between gap-3 px-1">
                <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-slate-500">{{ number_format($matchCount) }} {{ \Illuminate\Support\Str::plural('match', $matchCount) }} in play · grouped by league</p>
                <p class="hidden items-center gap-1.5 text-[9px] text-slate-500 sm:flex"><span class="h-1.5 w-1.5 rounded-full bg-rose-400"></span> Clock refreshes automatically</p>
            </div>

            @foreach ($grouped as $group)
                @php
                    $league = $group->first()->league;
                @endphp
                <section class="mt-4">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 px-1">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="grid h-8 w-8 shrink-0 place-items-center overflow-hidden rounded-md border border-[#d9ded7] bg-[#f7f7f2]">
                                @if ($league->logo_url)
                                    <img src="{{ $league->logo_url }}" alt="" class="h-5 w-5 object-contain" loading="lazy">
                                @else
                                    <span class="font-mono text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]">{{ mb_substr($league->short_name ?: $league->name, 0, 3) }}</span>
                                @endif
                            </span>
                            <div class="min-w-0">
                                <h2 class="truncate font-display text-[14px] font-bold tracking-[-0.02em] text-slate-100">{{ $league->name }}</h2>
                                <p class="truncate text-[9px] uppercase tracking-[0.1em] text-slate-500">{{ $league->country ?: 'International' }}</p>
                            </div>
                        </div>
                        <span class="badge shrink-0 text-rose-400"><span class="h-1 w-1 rounded-full bg-rose-500"></span> {{ $group->count() }} live</span>
                    </div>

                    <div class="grid gap-2.5 lg:grid-cols-2">
                        @foreach ($group as $fixture)
                            <x-live-match-card :fixture="$fixture" />
                        @endforeach
                    </div>
                </section>
            @endforeach

            {{ $fixtures->links() }}
        @else
            <x-empty-state class="mt-3" icon="activity" title="No matches in play" description="Nothing is live right now. Started games leave the prediction table, so check back here once the next fixtures kick off or browse the upcoming predictions." action-label="Upcoming predictions" :action-url="route('predictions.index')" />
        @endif

        <p class="mt-5 flex items-start gap-2 px-1 text-[10px] leading-relaxed text-slate-500">
            <i data-lucide="info" class="mt-0.5 h-3 w-3 shrink-0 text-slate-500"></i>
            <span>Live scores are pulled from the fixture feed and refresh automatically every minute. Pre-match picks stay visible for reference and are not valid for in-play betting.</span>
        </p>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const delay = 60000;
            const schedule = () => {
                window.setTimeout(() => {
                    const field = document.activeElement;
                    const editing = field && ['INPUT', 'SELECT', 'TEXTAREA'].includes(field.tagName);

                    if (document.visibilityState === 'visible' && !editing && !document.querySelector('[aria-modal="true"]')) {
                        window.location.reload();
                        return;
                    }

                    schedule();
                }, delay);
            };
            schedule();
        })();
    </script>
@endpush
