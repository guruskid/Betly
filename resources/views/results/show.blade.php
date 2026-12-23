@extends('layouts.app')

@section('title', $fixture->fixtureLabel().' result & full match outcome — Betly')
@section('description', 'Final score, half-time result, match statistics and settled model calls for '.$fixture->fixtureLabel().'.')

@include('partials.meta', [
    'canonicalUrl' => route('results.show', $fixture),
    'robots' => 'noindex, follow',
])

@section('content')
    <div class="shell py-6">
        <nav class="mb-3 flex items-center gap-2 text-[10px] text-slate-500">
            <a href="{{ route('results.index') }}" class="hover:text-slate-200">Results</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <span class="truncate text-slate-300">{{ $fixture->fixtureLabel() }}</span>
        </nav>

        {{-- Match result header --}}
        <section class="brand-band overflow-hidden rounded-xl text-[#f7f5ee]">
            <div class="grid gap-5 p-5 lg:grid-cols-[1fr_300px] lg:gap-8 lg:p-6">
                <div>
                    <div class="flex flex-wrap items-center gap-2 text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">
                        <span>{{ $fixture->league->name }}</span>
                        <span class="h-3 w-px bg-white/15"></span>
                        <span>{{ $fixture->kickoff_at->format('D j M Y · H:i') }}</span>
                        @if ($fixture->venue)
                            <span class="h-3 w-px bg-white/15"></span>
                            <span class="truncate">{{ $fixture->venue }}</span>
                        @endif
                        @if (($dataMode ?? 'demo') === 'demo')
                            <span class="rounded-full bg-white/10 px-2 py-0.5 text-[#e4c98f]">Sample fixture</span>
                        @endif
                    </div>

                    <div class="mt-5 grid grid-cols-[1fr_auto_1fr] items-center gap-3 sm:gap-5">
                        <div class="flex min-w-0 items-center gap-3">
                            <x-team-crest :team="$fixture->homeTeam" size="lg" />
                            <div class="min-w-0">
                                <p class="truncate text-[15px] font-bold text-[#f7f5ee] sm:text-lg">{{ $fixture->homeTeam->name }}</p>
                                <p class="mt-0.5 text-[9px] text-[#9ebbaa]">Home</p>
                            </div>
                        </div>

                        <div class="text-center">
                            <p class="font-display text-3xl font-bold tabular text-[#f7f5ee]">{{ $fixture->scoreline() ?? '–' }}</p>
                            <p class="mt-0.5 text-[9px] font-semibold">
                                @include('partials.fixture-clock', ['fixture' => $fixture, 'withCountdown' => false])
                            </p>
                            @if ($fixture->ht_home_score !== null && $fixture->ht_away_score !== null)
                                <p class="mt-0.5 text-[9px] text-[#9ebbaa]">HT {{ $fixture->ht_home_score }}–{{ $fixture->ht_away_score }}</p>
                            @endif
                        </div>

                        <div class="flex min-w-0 items-center justify-end gap-3 text-right">
                            <div class="min-w-0">
                                <p class="truncate text-[15px] font-bold text-[#f7f5ee] sm:text-lg">{{ $fixture->awayTeam->name }}</p>
                                <p class="mt-0.5 text-[9px] text-[#9ebbaa]">Away</p>
                            </div>
                            <x-team-crest :team="$fixture->awayTeam" size="lg" />
                        </div>
                    </div>
                </div>

                <div class="border-t border-white/10 pt-4 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
                    <p class="text-[9px] font-bold uppercase tracking-[0.1em] text-[#9ebbaa]">Full-time result</p>
                    <p class="mt-1 text-lg font-bold text-[#f7f5ee]">{{ $resultLabel ?? 'Result unavailable' }}</p>
                    <div class="mt-2 flex items-end justify-between gap-3">
                        <div>
                            <p class="text-[10px] text-[#9ebbaa]">Final score</p>
                            <p class="font-display text-3xl font-bold tabular text-[#c7e2d0]">{{ $fixture->scoreline() ?? '—' }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-[10px] text-[#9ebbaa]">Model calls settled</p>
                            <p class="font-display text-2xl font-bold tabular text-[#f7f5ee]">{{ $settledCount > 0 ? $wonCount.' / '.$settledCount : '—' }}</p>
                        </div>
                    </div>
                    <p class="mt-2 text-[10px] leading-relaxed text-[#9ebbaa]">
                        @if ($fixture->ht_home_score !== null && $fixture->ht_away_score !== null)
                            Half-time score {{ $fixture->ht_home_score }}–{{ $fixture->ht_away_score }}.
                        @endif
                        Match played on {{ $fixture->kickoff_at->format('j M Y') }}.
                    </p>
                </div>
            </div>
        </section>

        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
            {{-- Every published market call and how it settled --}}
            <main class="space-y-4">
                <section class="surface p-4 sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#e8ece7] pb-3">
                        <div>
                            <h2 class="font-display text-lg font-bold text-slate-100">Full match result</h2>
                            <p class="mt-0.5 text-[10px] text-slate-500">How each published market call for this match settled.</p>
                        </div>
                        <a href="{{ route('predictions.show', $fixture) }}" class="inline-flex items-center gap-1 text-[10px] font-semibold text-[#1d7047] hover:underline">
                            Pre-match analysis <i data-lucide="arrow-up-right" class="h-3 w-3"></i>
                        </a>
                    </div>

                    @if ($predictionsByCategory->isNotEmpty())
                        <div class="mt-4 space-y-5">
                            @foreach ($predictionsByCategory as $category => $group)
                                <div>
                                    <p class="text-[8px] font-bold uppercase tracking-[0.1em] text-slate-500">{{ $categoryLabels[$category] ?? ucfirst((string) $category) }}</p>
                                    <div class="mt-2 divide-y divide-[#edf0eb] overflow-hidden rounded-lg border border-[#e8ece7]">
                                        @foreach ($group as $prediction)
                                            @php
                                                $result = $prediction->result;
                                                $status = $result?->status;
                                                $statusValue = $status?->value ?? 'pending';
                                            @endphp
                                            <div class="flex flex-col gap-2 bg-[#fafcf9] px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-[11px] font-semibold text-slate-200">{{ $prediction->market->name }}</p>
                                                    <p class="truncate text-[11px] text-slate-300">{{ $prediction->outcome_label }}</p>
                                                    <p class="mt-0.5 truncate text-[10px] text-slate-500">Actual: {{ $result?->actual_outcome ?? '—' }}</p>
                                                </div>
                                                <div class="flex shrink-0 flex-col items-end gap-1">
                                                    <p class="text-[11px] font-bold tabular text-slate-200">{{ number_format((float) $prediction->probability, 1) }}%</p>
                                                    <span class="inline-flex items-center gap-1.5 text-[9px] font-bold uppercase tracking-[0.06em] {{ $statusValue === 'won' ? 'text-[#1d7047]' : ($statusValue === 'lost' ? 'text-rose-300' : 'text-slate-500') }}">
                                                        <span class="h-1 w-1 rounded-full bg-current"></span>{{ $status?->label() ?? 'Pending' }}
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <x-empty-state class="mt-4 border-0 bg-transparent" icon="clock" title="No settled market calls" description="No published model calls are available for this match on your current plan." />
                    @endif
                </section>
            </main>

            {{-- Match facts and statistics --}}
            <aside class="space-y-4">
                <div class="surface p-4">
                    <h2 class="font-display text-base font-bold text-slate-100">Match details</h2>
                    <dl class="mt-3 space-y-2 text-[10px]">
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500">Competition</dt>
                            <dd class="text-right font-semibold text-slate-200">{{ $fixture->league->name }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500">Kick-off</dt>
                            <dd class="text-right font-semibold text-slate-200">{{ $fixture->kickoff_at->format('j M Y, H:i') }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500">Status</dt>
                            <dd class="text-right font-semibold text-slate-200">{{ $fixture->status->label() }}</dd>
                        </div>
                        @if ($fixture->venue)
                            <div class="flex items-start justify-between gap-3">
                                <dt class="text-slate-500">Venue</dt>
                                <dd class="text-right font-semibold text-slate-200">{{ $fixture->venue }}</dd>
                            </div>
                        @endif
                        @if ($fixture->round)
                            <div class="flex items-start justify-between gap-3">
                                <dt class="text-slate-500">Round</dt>
                                <dd class="text-right font-semibold text-slate-200">{{ $fixture->round }}</dd>
                            </div>
                        @endif
                        @if ($fixture->season)
                            <div class="flex items-start justify-between gap-3">
                                <dt class="text-slate-500">Season</dt>
                                <dd class="text-right font-semibold text-slate-200">{{ $fixture->season }}</dd>
                            </div>
                        @endif
                        @if ($fixture->ht_home_score !== null && $fixture->ht_away_score !== null)
                            <div class="flex items-start justify-between gap-3">
                                <dt class="text-slate-500">Half-time</dt>
                                <dd class="text-right font-semibold text-slate-200">{{ $fixture->ht_home_score }}–{{ $fixture->ht_away_score }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>

                @if ($homeStats || $awayStats)
                    <div class="surface p-4">
                        <h2 class="font-display text-base font-bold text-slate-100">Match statistics</h2>
                        <div class="mt-3 flex items-center justify-between text-[8px] font-bold uppercase tracking-[0.08em] text-slate-500">
                            <span class="truncate">{{ $fixture->homeTeam->short_name ?: $fixture->homeTeam->name }}</span>
                            <span class="truncate text-right">{{ $fixture->awayTeam->short_name ?: $fixture->awayTeam->name }}</span>
                        </div>
                        <div class="mt-2 space-y-2">
                            @foreach ([
                                ['Possession', $homeStats?->possession, $awayStats?->possession, '%'],
                                ['Shots', $homeStats?->shots, $awayStats?->shots, ''],
                                ['On target', $homeStats?->shots_on_target, $awayStats?->shots_on_target, ''],
                                ['Corners', $homeStats?->corners, $awayStats?->corners, ''],
                                ['Yellow cards', $homeStats?->yellow_cards, $awayStats?->yellow_cards, ''],
                                ['Red cards', $homeStats?->red_cards, $awayStats?->red_cards, ''],
                                ['xG', $homeStats?->xg, $awayStats?->xg, ''],
                                ['Fouls', $homeStats?->fouls, $awayStats?->fouls, ''],
                                ['Offsides', $homeStats?->offsides, $awayStats?->offsides, ''],
                            ] as [$label, $homeValue, $awayValue, $suffix])
                                @if ($homeValue !== null || $awayValue !== null)
                                    <div class="flex items-center justify-between gap-2 text-[9px]">
                                        <span class="w-11 font-semibold text-slate-200">{{ $homeValue !== null ? $homeValue.$suffix : '—' }}</span>
                                        <span class="uppercase tracking-[0.06em] text-slate-500">{{ $label }}</span>
                                        <span class="w-11 text-right font-semibold text-slate-200">{{ $awayValue !== null ? $awayValue.$suffix : '—' }}</span>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif

                <a href="{{ route('results.index') }}" class="inline-flex items-center gap-1.5 text-[10px] font-semibold text-[#1d7047] hover:underline">
                    <i data-lucide="arrow-left" class="h-3 w-3"></i> All results
                </a>
            </aside>
        </div>
    </div>
@endsection
