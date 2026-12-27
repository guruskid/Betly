@extends('layouts.app')

@section('hide-footer', '1')
@section('title', 'Football Predictions Today & AI Match Odds | Betly')
@section('description', 'AI football predictions for today and upcoming matches: transparent model probabilities, confidence ratings, recent form, head-to-head stats and a bet slip.')

@include('partials.meta', [
    'structuredData' => [
        \App\Support\SeoStructuredData::organization(),
        \App\Support\SeoStructuredData::website(),
    ],
])

@php
    $selectedFixtureId = $selected?->id;
    $fixtureInSlip = $selectedFixtureId && $slipSelections->contains(fn ($selection) => $selection->fixture_id === $selectedFixtureId);
    $slipProbability = $slipSelections->reduce(fn ($carry, $prediction) => $carry * ((float) $prediction->probability / 100), 1.0) * 100;
    $selectedGroups = $selectedMarkets;
    $freeMarkets = config('plans.free_markets', []);
    $bestLocked = $selectedPrediction && ! $accountHasPremium && ! in_array($selectedPrediction->market->code, $freeMarkets, true);
    $planLimit = $accountMaxSelections ?? config('plans.free_builder_limit', 3);
    $planLimitLabel = $planLimit >= PHP_INT_MAX ? 'unlimited' : $planLimit;
    $liveSettled = (int) ($stats['settled'] ?? 0);
    $backtestSettled = (int) ($stats['backtest_settled'] ?? 0);
    $showBacktest = $liveSettled === 0 && $backtestSettled > 0;
@endphp

@section('content')
    <div class="prediction-desk shell flex flex-col py-4 pb-20 lg:h-[calc(100vh-92px)] lg:min-h-[640px] lg:overflow-hidden lg:pb-4">
        {{-- Desk header --}}
        <div class="mb-3 overflow-hidden brand-band rounded-xl px-4 py-3.5 sm:px-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2 text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">
                        <span>Prediction desk</span>
                        <span class="h-3 w-px bg-white/15"></span>
                        <span>{{ now()->format('l, j F') }}</span>
                        <span class="h-3 w-px bg-white/15"></span>
                        <span class="{{ $dataMode === 'demo' ? 'text-[#e4c98f]' : 'text-[#c7e2d0]' }}">{{ $dataMode === 'demo' ? 'Sample data' : 'Live data' }}</span>
                    </div>
                    <h1 class="mt-1 font-display text-[26px] font-bold tracking-[-0.03em] text-[#f7f5ee]">{{ \App\Support\SportCatalog::label($activeSport ?? null) }} predictions today</h1>
                    @if ($sampleFallback ?? false)
                        <p class="mt-1 text-[9px] font-semibold text-[#e4c98f]">No live fixtures in this view — showing the labelled sample dataset instead.</p>
                    @endif
                </div>
                <div class="flex items-center gap-5">
                    <div class="hidden sm:block" @if ($showBacktest) title="Retrospective model results for finished matches; not live published picks." @endif>
                        <p class="text-[9px] font-bold uppercase tracking-[0.1em] text-[#9ebbaa]">{{ $showBacktest ? 'Backtest accuracy' : 'Accuracy' }}</p>
                        <p class="mt-0.5 text-lg font-bold tabular text-[#f7f5ee]">{{ $liveSettled > 0 ? $stats['accuracy'].'%' : ($showBacktest ? $stats['backtest_accuracy'].'%' : '—') }}</p>
                    </div>
                    <div class="hidden sm:block" @if ($showBacktest) title="Retrospective model results for finished matches; not live published picks." @endif>
                        <p class="text-[9px] font-bold uppercase tracking-[0.1em] text-[#9ebbaa]">{{ $showBacktest ? 'Backtest settled' : 'Settled' }}</p>
                        <p class="mt-0.5 text-lg font-bold tabular text-[#f7f5ee]">{{ number_format($liveSettled > 0 ? $liveSettled : ($showBacktest ? $backtestSettled : 0)) }}</p>
                    </div>
                    <a href="{{ route('builder.index') }}" class="inline-flex items-center justify-center rounded-lg bg-[#f7f7f2] px-3.5 py-2 text-[11px] font-semibold text-[#103d2a] transition hover:bg-white">Full builder</a>
                </div>
            </div>
        </div>

        <x-sport-tabs :active="$activeSport ?? null" route="home" class="mb-3" />

        <div class="prediction-desk-columns grid min-h-0 flex-1 gap-3 lg:grid-cols-[290px_minmax(0,1fr)_300px]">
            {{-- Match list --}}
            <aside class="surface flex min-h-0 flex-col">
                <form method="GET" action="{{ route('home') }}" data-ajax="true" class="space-y-2 border-b border-[#e8ece7] p-3">
                    <input type="hidden" name="sport" value="{{ $activeSport ?? \App\Support\SportCatalog::default() }}">
                    <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-500"></i>
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search team or league" class="input h-9 pl-9 pr-9 text-xs" aria-label="Search teams or leagues">
                        <button type="submit" class="absolute right-1 top-1/2 grid h-7 w-7 -translate-y-1/2 place-items-center rounded-md text-slate-500 hover:bg-[#edf0eb] hover:text-slate-200" aria-label="Search"><i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></button>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <select name="league" class="select h-9 text-xs" onchange="this.form.requestSubmit()" aria-label="Filter by league">
                            <option value="">All leagues</option>
                            @foreach ($leagues as $league)
                                <option value="{{ $league->id }}" @selected((string) ($filters['league'] ?? '') === (string) $league->id)>{{ $league->filterLabel() }} ({{ $league->matches_count }})</option>
                            @endforeach
                        </select>
                        <select name="date" class="select h-9 text-xs" onchange="this.form.requestSubmit()" aria-label="Filter by date">
                            <option value="all" @selected(($filters['date'] ?? 'all') === 'all')>All dates</option>
                            <option value="today" @selected(($filters['date'] ?? '') === 'today')>Today</option>
                            <option value="tomorrow" @selected(($filters['date'] ?? '') === 'tomorrow')>Tomorrow</option>
                            <option value="weekend" @selected(($filters['date'] ?? '') === 'weekend')>Weekend</option>
                        </select>
                    </div>
                </form>

                <div class="flex items-center justify-between border-b border-[#e8ece7] px-3 py-2.5">
                    <span class="text-[10px] font-bold uppercase tracking-[0.1em] text-slate-500">{{ $fixtures->count() }} matches · strongest first</span>
                    <a href="{{ route('predictions.index') }}" class="text-[10px] font-semibold text-[#1d7047] hover:underline">All predictions</a>
                </div>

                <div class="prediction-match-list max-h-[380px] min-h-0 flex-1 overflow-y-auto lg:max-h-none">
                    @forelse ($fixtures as $fixture)
                        @php
                            $pick = $fixture->bestPrediction();
                            $isSelected = $selectedFixtureId === $fixture->id;
                            $link = route('home', array_merge(request()->except('fixture'), ['fixture' => $fixture->id]));
                            $pickInSlip = $pick && $slipSelections->contains(fn ($selection) => $selection->id === $pick->id);
                            $listFixtureInSlip = $slipSelections->contains(fn ($selection) => $selection->fixture_id === $fixture->id);
                            $pickLocked = $pick && ! $accountHasPremium && ! in_array($pick->market->code, $freeMarkets, true);
                        @endphp
                        <div class="flex items-stretch border-l-2 transition {{ $isSelected ? 'border-[#1f7a4d] bg-[#edf4ee]' : 'border-transparent hover:bg-[#f4f7f2]' }}" data-builder-sync="fixture-row-{{ $fixture->id }}">
                        <a href="{{ $link }}" data-ajax="true" @if ($isSelected) data-current="1" @endif class="min-w-0 flex-1 px-3 py-2.5">
                            <div class="flex items-center justify-between gap-2 text-[9px] text-slate-500">
                                <span class="flex min-w-0 items-center gap-1.5">
                                    <span class="truncate">{{ $fixture->league->short_name }}</span>
                                    @if ($fixture->has_analysis ?? false)
                                        <span class="inline-flex shrink-0 items-center gap-0.5 rounded bg-[#edf4ee] px-1 py-0.5 text-[7px] font-bold uppercase tracking-[0.04em] text-[#1d7047]" title="AI review available">
                                            <i data-lucide="sparkles" class="h-2 w-2"></i>AI
                                        </span>
                                    @endif
                                </span>
                                <span class="shrink-0 font-semibold">
                                    @include('partials.fixture-clock', ['fixture' => $fixture])
                                </span>
                            </div>
                            <div class="mt-1.5 flex items-center justify-between gap-2">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex items-center justify-between gap-1.5">
                                        <div class="flex min-w-0 items-center gap-1.5">
                                            <x-team-crest :team="$fixture->homeTeam" size="xs" />
                                            <span class="truncate text-[11px] font-semibold text-slate-200">{{ $fixture->homeTeam->short_name ?: $fixture->homeTeam->name }}</span>
                                        </div>
                                        @if ($fixture->scoreline() && ($fixture->status->isLive() || $fixture->status->isFinished()))
                                            <span class="shrink-0 text-[10px] font-bold tabular text-slate-300">{{ $fixture->home_score }}</span>
                                        @endif
                                    </div>
                                    <div class="flex items-center justify-between gap-1.5">
                                        <div class="flex min-w-0 items-center gap-1.5">
                                            <x-team-crest :team="$fixture->awayTeam" size="xs" />
                                            <span class="truncate text-[11px] font-semibold text-slate-200">{{ $fixture->awayTeam->short_name ?: $fixture->awayTeam->name }}</span>
                                        </div>
                                        @if ($fixture->scoreline() && ($fixture->status->isLive() || $fixture->status->isFinished()))
                                            <span class="shrink-0 text-[10px] font-bold tabular text-slate-300">{{ $fixture->away_score }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    @if ($pick)
                                        <p class="text-[12px] font-bold tabular text-[#1d7047]">{{ number_format((float) $pick->probability, 0) }}%</p>
                                        <p class="max-w-[90px] truncate text-[8px] text-slate-500">{{ $pick->market->name }}</p>
                                    @elseif ($fixture->has_premium_pick ?? false)
                                        <a href="{{ route('pricing') }}" class="text-[9px] font-bold text-[#1d7047]">Pro pick</a>
                                        <p class="text-[8px] text-slate-500">Unlock</p>
                                    @elseif ($fixture->predictions_exists ?? false)
                                        <p class="text-[9px] text-slate-500">No data</p>
                                    @else
                                        <p class="text-[9px] text-slate-500">Pending</p>
                                    @endif
                                </div>
                            </div>
                        </a>
                        @if ($pick && $fixture->isPredictionOpen() && $pick->isDirectlyBookable($fixture))
                            <div class="flex shrink-0 items-center pr-2">
                                @if ($pickInSlip || $listFixtureInSlip)
                                    <span class="grid h-7 w-7 place-items-center rounded-md border border-[#cfe0d4] bg-[#f5faf6] text-[#1d7047]" title="Already in your builder" aria-label="Already in your builder">
                                        <i data-lucide="check" class="h-3 w-3"></i>
                                    </span>
                                @elseif ($pickLocked)
                                    <a href="{{ route('pricing') }}" class="grid h-7 w-7 place-items-center rounded-md border border-[#d9ded7] bg-[#f7f7f2] text-[#1d7047]" title="Unlock this market with Pro" aria-label="Unlock this market with Pro">
                                        <i data-lucide="lock" class="h-3 w-3"></i>
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('builder.add', $pick) }}" data-builder-add>
                                        @csrf
                                        <button type="submit" class="grid h-7 w-7 place-items-center rounded-md border border-[#cfe0d4] bg-[#f5faf6] text-[#1d7047] transition hover:border-[#1f7a4d] hover:bg-[#e9f3ec]" title="Add {{ $pick->outcome_label }} to builder" aria-label="Add {{ $pick->outcome_label }} to builder">
                                            <i data-lucide="plus" class="h-3 w-3"></i>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @elseif ($pick && $fixture->isPredictionOpen())
                            <div class="flex shrink-0 items-center pr-2">
                                <span class="rounded-md border border-[#e3e8e2] bg-[#fbfcfa] px-1.5 py-1 text-[7px] font-bold uppercase tracking-[0.04em] text-slate-500" title="No enabled bookmaker currently lists this fixture and market for a direct code">{{ $fixture->isWithinBookmakerListingWindow() ? 'N/A' : 'Later' }}</span>
                            </div>
                        @elseif (($fixture->has_premium_pick ?? false) && $fixture->isPredictionOpen())
                            <div class="flex shrink-0 items-center pr-2">
                                <a href="{{ route('pricing') }}" class="grid h-7 w-7 place-items-center rounded-md border border-[#d9ded7] bg-[#f7f7f2] text-[#1d7047]" title="Unlock this market with Pro" aria-label="Unlock this market with Pro">
                                    <i data-lucide="lock" class="h-3 w-3"></i>
                                </a>
                            </div>
                        @endif
                        </div>
                    @empty
                        <div class="p-6 text-center">
                            <i data-lucide="search" class="mx-auto h-5 w-5 text-slate-500"></i>
                            <p class="mt-2 text-xs font-semibold text-slate-300">No matches found</p>
                            <p class="mt-1 text-[10px] text-slate-500">Try clearing the filters.</p>
                        </div>
                    @endforelse
                </div>
            </aside>

            {{-- Selected match --}}
            <section class="surface flex min-h-0 flex-col">
                @if ($selected)
                    <div class="border-b border-[#e8ece7] p-4">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2">
                                @if ($selected->league->logo_url)
                                    <img src="{{ $selected->league->logo_url }}" alt="" class="h-5 w-5 object-contain">
                                @endif
                                <div class="min-w-0">
                                    <p class="truncate text-[11px] font-semibold text-slate-200">{{ $selected->league->name }}</p>
                                    <p class="text-[9px] text-slate-500">{{ $selected->kickoff_at->format('D j M · H:i') }} @if($selected->venue) · {{ $selected->venue }} @endif</p>
                                </div>
                            </div>
                            <a href="{{ route('predictions.show', $selected) }}" class="shrink-0 text-[10px] font-semibold text-[#1d7047] hover:underline">Full analysis</a>
                        </div>

                        <div class="prediction-team-row mt-4 grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <x-team-crest :team="$selected->homeTeam" size="md" />
                                <p class="truncate text-[13px] font-bold text-slate-200">{{ $selected->homeTeam->short_name ?: $selected->homeTeam->name }}</p>
                            </div>
                            <div class="text-center">
                                @if ($selected->scoreline() && ($selected->status->isLive() || $selected->status->isFinished()))
                                    <p class="font-display text-xl font-bold tabular text-slate-200">{{ $selected->scoreline() }}</p>
                                    <p class="text-[8px] font-bold uppercase tracking-[0.08em]">
                                        @include('partials.fixture-clock', ['fixture' => $selected, 'withCountdown' => false])
                                    </p>
                                @else
                                    <p class="text-[11px] font-bold tabular text-slate-400">
                                        @include('partials.fixture-clock', ['fixture' => $selected, 'dateFormat' => 'H:i', 'withCountdown' => false])
                                    </p>
                                    <p class="text-[8px] uppercase tracking-[0.08em] text-slate-500">Kick-off</p>
                                @endif
                            </div>
                            <div class="flex min-w-0 items-center justify-end gap-2.5 text-right">
                                <p class="truncate text-[13px] font-bold text-slate-200">{{ $selected->awayTeam->short_name ?: $selected->awayTeam->name }}</p>
                                <x-team-crest :team="$selected->awayTeam" size="md" />
                            </div>
                        </div>
                    </div>

                    <div class="prediction-content min-h-0 flex-1 overflow-y-auto p-4">
                        @if ($selectedPrediction)
                            <div class="rounded-xl bg-[#edf4ee] p-3.5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="flex items-center gap-1.5 text-[9px] font-bold uppercase tracking-[0.08em] text-slate-500">
                                            <span>Best pick · {{ $selectedPrediction->market->name }}</span>
                                            <x-market-help :market="$selectedPrediction->market" />
                                        </p>
                                        <p class="mt-1 text-[15px] font-bold text-slate-200">{{ $selectedPrediction->outcome_label }}</p>
                                    </div>
                                    <p class="shrink-0 font-display text-2xl font-bold tabular text-[#1d7047]">{{ number_format((float) $selectedPrediction->probability, 1) }}<span class="text-xs">%</span></p>
                                </div>
                                <x-probability-bar :probability="$selectedPrediction->probability" :confidence="$selectedPrediction->confidence" class="mt-2.5" :show-label="false" />
                                @if ($selectedPrediction->odds !== null)
                                    <p class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[9px] text-slate-500">
                                        <span>Best odds <span class="font-mono font-semibold text-slate-300" title="Best bookmaker odds">{{ number_format((float) $selectedPrediction->odds, 2) }}</span></span>
                                        @if ($selectedPrediction->value_edge !== null)
                                            <span class="{{ (float) $selectedPrediction->value_edge > 0 ? 'font-semibold text-[#1d7047]' : 'text-slate-500' }}" title="Model probability minus bookmaker implied probability">
                                                {{ (float) $selectedPrediction->value_edge > 0 ? '+' : '' }}{{ number_format((float) $selectedPrediction->value_edge, 1) }}% edge
                                            </span>
                                        @endif
                                    </p>
                                @endif
                                <p class="mt-2 line-clamp-2 text-[10px] leading-relaxed text-slate-500">{{ $selectedPrediction->explanation }}</p>
                                <div class="mt-3 flex items-center gap-2" data-builder-sync="selected-pick-actions">
                                    @if ($bestLocked)
                                        <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-[#1f7a4d] px-3 py-1.5 text-[10px] font-bold text-white hover:bg-[#19633f]"><i data-lucide="lock" class="h-3 w-3"></i> Unlock with Pro</a>
                                    @elseif ($fixtureInSlip)
                                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-[#cfe0d4] px-3 py-1.5 text-[10px] font-semibold text-[#1d7047]"><i data-lucide="check" class="h-3 w-3"></i> In bet slip</span>
                                    @elseif (! $selectedPrediction->isDirectlyBookable($selected))
                                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-[#d9ded7] bg-[#f7f7f2] px-3 py-1.5 text-[10px] font-semibold text-slate-500"><i data-lucide="clock" class="h-3 w-3"></i> {{ $selected->isWithinBookmakerListingWindow() ? 'Not available for direct code' : 'Listed closer to kick-off' }}</span>
                                    @else
                                        <form method="POST" action="{{ route('builder.add', $selectedPrediction) }}" data-builder-add>
                                            @csrf
                                            <button type="submit" class="btn-primary btn-sm"><i data-lucide="plus" class="h-3 w-3"></i> Add to slip</button>
                                        </form>
                                    @endif
                                    <span class="text-[9px] text-slate-500">{{ $selectedPrediction->confidence->label() }} confidence</span>
                                </div>
                            </div>
                        @elseif ($selected->has_premium_pick ?? false)
                            <div class="rounded-xl border border-[#dce7dd] bg-[#edf4ee] p-5 text-center">
                                <p class="text-xs font-semibold text-[#1d7047]">Premium analysis available</p>
                                <p class="mt-1 text-[10px] text-slate-500">Unlock Pro to see the model's pick for this match.</p>
                                <a href="{{ route('pricing') }}" class="btn-primary btn-sm mt-3">Upgrade to Pro</a>
                            </div>
                        @elseif ($selected?->has_unreliable_predictions)
                            <div class="rounded-xl border border-dashed border-[#d9ded7] p-5 text-center">
                                <p class="text-xs font-semibold text-slate-300">Insufficient data</p>
                                <p class="mt-1 text-[10px] text-slate-500">Neither side has a completed match in the dataset, so no model call is published yet.</p>
                            </div>
                        @else
                            <div class="rounded-xl border border-dashed border-[#d9ded7] p-5 text-center">
                                <p class="text-xs font-semibold text-slate-300">Analysis pending</p>
                                <p class="mt-1 text-[10px] text-slate-500">Markets will appear when the engine has enough data.</p>
                            </div>
                        @endif

                        @php
                            $homeReview = $selectedAnalysis?->payload['analysis'] ?? [];
                            $reviewTeams = $homeReview['team_analysis'] ?? [];
                            $reviewMarkets = $homeReview['market_analysis'] ?? [];
                            $reviewMissing = $homeReview['data_quality']['missing_information'] ?? [];
                            $reviewDisagreement = array_slice($homeReview['model_disagreement'] ?? [], 0, 2);
                        @endphp
                        <div class="mt-3 rounded-xl border border-[#e3e8e2] bg-[#fafcf9] p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="flex items-center gap-1 text-[9px] font-bold uppercase tracking-[0.1em] text-slate-500">
                                    <i data-lucide="sparkles" class="h-3 w-3 text-[#1d7047]"></i> AI review
                                </p>
                                @if ($selectedAnalysis)
                                    <span class="rounded-full border border-[#d7e5da] bg-[#f1f7f2] px-2 py-0.5 text-[7px] font-bold uppercase tracking-[0.05em] text-[#1d7047]">
                                        {{ $selectedAnalysis->source === 'qwen' ? 'Qwen3' : 'Deterministic' }}
                                    </span>
                                @endif
                            </div>
                            @if ($selectedAnalysis)
                                <p class="mt-1.5 text-[10px] leading-relaxed text-slate-400">{{ $selectedAnalysis->summary }}</p>

                                @if (($reviewTeams['home'] ?? '') !== '' || ($reviewTeams['away'] ?? '') !== '')
                                    <div class="mt-2 space-y-1 border-t border-[#eef1ec] pt-2">
                                        @if (($reviewTeams['home'] ?? '') !== '')
                                            <p class="text-[9px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">{{ $selected->homeTeam->short_name ?: $selected->homeTeam->name }}:</span> {{ $reviewTeams['home'] }}</p>
                                        @endif
                                        @if (($reviewTeams['away'] ?? '') !== '')
                                            <p class="text-[9px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">{{ $selected->awayTeam->short_name ?: $selected->awayTeam->name }}:</span> {{ $reviewTeams['away'] }}</p>
                                        @endif
                                    </div>
                                @endif

                                @if ($reviewMarkets !== [])
                                    <div class="mt-2 space-y-1 border-t border-[#eef1ec] pt-2">
                                        @foreach (array_slice($reviewMarkets, 0, 2) as $note)
                                            <p class="text-[9px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">{{ $note['market_name'] ?? $note['market_code'] }}:</span> {{ $note['assessment'] }}</p>
                                        @endforeach
                                    </div>
                                @endif

                                @if ($reviewDisagreement !== [])
                                    <div class="mt-2 space-y-1 border-t border-[#eef1ec] pt-2">
                                        @foreach ($reviewDisagreement as $item)
                                            <p class="text-[9px] leading-relaxed text-amber-300/80"><span class="font-semibold">Models differ:</span> {{ $item }}</p>
                                        @endforeach
                                    </div>
                                @endif

                                @if ($reviewMissing !== [])
                                    <p class="mt-2 text-[8px] leading-relaxed text-slate-500">Missing: {{ implode(', ', array_slice($reviewMissing, 0, 3)) }}</p>
                                @endif

                                <p class="mt-2 text-[7px] uppercase tracking-[0.05em] text-slate-600">AI review of model output · not a separate prediction</p>
                            @else
                                <p class="mt-1.5 text-[9px] leading-relaxed text-slate-500">The AI review for this match is being prepared. Probabilities above come from the mathematical model.</p>
                            @endif
                        </div>

                        @if ($selectedGroups->isNotEmpty())
                            <div class="mt-5 flex items-center justify-between">
                                <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-slate-500">Market probabilities</p>
                                @if ($selectedPrediction)
                                    <p class="text-[8px] uppercase tracking-[0.06em] text-slate-500">{{ $selectedPrediction->model_version }}</p>
                                @endif
                            </div>
                            @if (! $selectedGroups->contains(fn ($group) => $group->contains(fn ($prediction) => $prediction->odds !== null)))
                                <p class="mt-1 text-[9px] text-slate-500">Bookmaker odds are not listed for this match.</p>
                            @endif
                            <div class="mt-2 space-y-2">
                                @foreach ($selectedGroups as $group)
                                    @php
                                        $market = $group->first()->market;
                                        $top = $group->sortByDesc('probability')->first();
                                        $outcomes = $group->sortByDesc('probability')->take(3);
                                        $marketLocked = ! $accountHasPremium && ! in_array($market->code, $freeMarkets, true);
                                    @endphp
                                    @if ($marketLocked)
                                        <div class="overflow-hidden rounded-lg border border-[#e3e6df] bg-[#fbfcfa]">
                                            <div class="flex items-center justify-between gap-2 border-b border-[#eef1ec] px-3 py-2">
                                                <p class="flex items-center gap-1.5 text-[9px] font-bold uppercase tracking-[0.08em] text-slate-500">
                                                    <span>{{ $market->name }}</span>
                                                    <x-market-help :market="$market" />
                                                </p>
                                                <span class="rounded-full bg-[#edf4ee] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">Pro</span>
                                            </div>
                                            <div class="relative px-3 py-2.5">
                                                <div class="flex items-center gap-2 blur-[3px] select-none">
                                                    <p class="min-w-0 flex-1 truncate text-[11px] font-semibold text-slate-300">{{ $top->outcome_label }}</p>
                                                    <span class="text-[11px] font-semibold tabular text-slate-400">{{ number_format((float) $top->probability, 1) }}%</span>
                                                </div>
                                                <a href="{{ route('pricing') }}" class="absolute inset-0 flex items-center justify-center gap-1.5 bg-[#fbfcfa]/55 text-[9px] font-bold uppercase tracking-[0.05em] text-[#1d7047] hover:bg-[#fbfcfa]/35">
                                                    <i data-lucide="lock" class="h-3 w-3"></i> Unlock
                                                </a>
                                            </div>
                                        </div>
                                    @else
                                        <div class="rounded-lg border border-[#e8ece7]">
                                            <div class="flex items-center justify-between gap-2 border-b border-[#eef1ec] bg-[#fafcf9] px-3 py-2">
                                                <p class="flex items-center gap-1.5 text-[9px] font-bold uppercase tracking-[0.08em] text-slate-500">
                                                    <span>{{ $market->name }}</span>
                                                    <x-market-help :market="$market" />
                                                </p>
                                                <div class="flex items-center gap-1.5" data-builder-sync="market-{{ $market->id }}-actions">
                                                    @unless ($group->contains(fn ($prediction): bool => $prediction->is_recommended))
                                                        <span class="rounded-full border border-[#e3e8e2] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.05em] text-slate-500">No strong call</span>
                                                    @endunless
                                                    @if (! $fixtureInSlip && $top->isDirectlyBookable($selected))
                                                        <form method="POST" action="{{ route('builder.add', $top) }}" data-builder-add>
                                                            @csrf
                                                            <button type="submit" class="inline-flex items-center gap-1 rounded-md border border-[#cfe0d4] bg-[#f3f8f4] px-2 py-1 text-[9px] font-bold uppercase tracking-[0.05em] text-[#1d7047] transition hover:border-[#1f7a4d] hover:bg-[#e9f3ec]" title="Add {{ $top->outcome_label }} to slip">
                                                                <i data-lucide="plus" class="h-3 w-3"></i> Add
                                                            </button>
                                                        </form>
                                                    @elseif (! $fixtureInSlip)
                                                        <span class="rounded-full border border-[#e3e8e2] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.05em] text-slate-500">{{ $selected->isWithinBookmakerListingWindow() ? 'Unavailable' : 'Listed later' }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="divide-y divide-[#f1f4ef]">
                                                @foreach ($outcomes as $outcome)
                                                    <div class="flex items-center gap-2 px-3 py-2">
                                                        <div class="min-w-0 flex-1">
                                                            <p class="truncate text-[11px] {{ $outcome->is_recommended ? 'font-semibold text-slate-200' : 'text-slate-500' }}">{{ $outcome->outcome_label }}</p>
                                                            @if ($outcome->odds !== null)
                                                                <p class="mt-0.5 flex items-center gap-1.5 text-[8px] text-slate-500">
                                                                    <span>Odds <span class="font-mono font-semibold text-slate-300" title="Best bookmaker odds">{{ number_format((float) $outcome->odds, 2) }}</span></span>
                                                                    @if ($outcome->value_edge !== null)
                                                                        <span class="{{ (float) $outcome->value_edge > 0 ? 'font-semibold text-[#1d7047]' : 'text-slate-500' }}" title="Model probability minus bookmaker implied probability">
                                                                            {{ (float) $outcome->value_edge > 0 ? '+' : '' }}{{ number_format((float) $outcome->value_edge, 1) }}% edge
                                                                        </span>
                                                                    @endif
                                                                </p>
                                                            @endif
                                                        </div>
                                                        <span class="w-10 text-right text-[11px] font-semibold tabular {{ $outcome->is_recommended ? 'text-[#1d7047]' : 'text-slate-500' }}">{{ number_format((float) $outcome->probability, 1) }}%</span>
                                                        <div class="h-1 w-16 overflow-hidden rounded-full bg-[#edf0eb]">
                                                            <div class="h-full rounded-full {{ $outcome->confidence->barClasses() }}" style="width: {{ min(100, (float) $outcome->probability) }}%"></div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                            <div class="mt-3 flex items-center justify-between gap-2">
                                <a href="{{ route('predictions.show', $selected) }}" class="inline-flex items-center gap-1 text-[10px] font-semibold text-[#1d7047] hover:underline">Full analysis <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                                @if (! $accountHasPremium)
                                    <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-500 hover:text-[#1d7047]"><i data-lucide="lock" class="h-3 w-3"></i> All markets from ₦5,000/week</a>
                                @endif
                            </div>
                        @endif
                    </div>
                @else
                    <div class="flex flex-1 flex-col items-center justify-center p-8 text-center">
                        <i data-lucide="calendar-days" class="h-6 w-6 text-slate-400"></i>
                        <p class="mt-3 text-sm font-semibold text-slate-300">No fixture selected</p>
                        <p class="mt-1 text-[11px] text-slate-500">Choose a match from the list to see its prediction.</p>
                    </div>
                @endif
            </section>

            {{-- Bet slip --}}
            <aside id="bet-slip" class="surface flex min-h-0 scroll-mt-24 flex-col">
                <div class="flex items-center justify-between border-b border-[#e8ece7] px-4 py-3">
                    <div>
                        <p class="font-display text-base font-bold text-slate-200">Bet slip</p>
                        <p class="text-[9px] text-slate-500">{{ $slipSelections->count() }} of {{ $planLimitLabel }} selections</p>
                    </div>
                    @if ($slipSelections->isNotEmpty())
                        <form method="POST" action="{{ route('builder.clear') }}" data-ajax="true">
                            @csrf
                            <button type="submit" class="text-[9px] font-semibold uppercase tracking-[0.06em] text-slate-500 hover:text-rose-300">Clear</button>
                        </form>
                    @endif
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto">
                    @forelse ($slipSelections as $selection)
                        <div class="border-b border-[#f1f4ef] px-4 py-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-[11px] font-semibold text-slate-200">{{ $selection->fixture->homeTeam->short_name ?: $selection->fixture->homeTeam->name }} vs {{ $selection->fixture->awayTeam->short_name ?: $selection->fixture->awayTeam->name }}</p>
                                    <p class="mt-0.5 truncate text-[9px] text-slate-500">{{ $selection->market->name }} · {{ $selection->outcome_label }}</p>
                                </div>
                                <form method="POST" action="{{ route('builder.remove', $selection) }}" data-ajax="true">
                                    @csrf
                                    <button type="submit" class="text-slate-500 hover:text-rose-300" title="Remove selection" aria-label="Remove {{ $selection->outcome_label }}"><i data-lucide="x" class="h-3 w-3"></i></button>
                                </form>
                            </div>
                            <div class="mt-1.5 flex items-center justify-between">
                                <span class="text-[9px] text-slate-500">{{ $selection->fixture->kickoff_at->format('D H:i') }}</span>
                                <span class="text-[11px] font-bold tabular text-[#1d7047]">{{ number_format((float) $selection->probability, 1) }}%</span>
                            </div>
                        </div>
                    @empty
                        <div class="flex flex-col items-center justify-center px-5 py-8 text-center">
                            <span class="grid h-10 w-10 place-items-center rounded-full bg-[#edf4ee] text-[#1d7047]"><i data-lucide="layers" class="h-4 w-4"></i></span>
                            <p class="mt-3 text-xs font-bold text-slate-300">Your slip is empty</p>
                            <p class="mt-1 max-w-[190px] text-[10px] leading-relaxed text-slate-500">Pick a match, add one of its model picks, then choose a bookmaker.</p>
                            <div class="mt-4 w-full max-w-[190px] space-y-1.5 text-left">
                                @foreach ([['1', 'Choose a match'], ['2', 'Add a prediction'], ['3', 'Choose a bookmaker']] as $step)
                                    <div class="flex items-center gap-2 rounded-lg bg-[#fafcf9] px-2.5 py-1.5">
                                        <span class="grid h-4 w-4 place-items-center rounded-full bg-[#e3ece1] text-[8px] font-bold text-[#1d7047]">{{ $step[0] }}</span>
                                        <span class="text-[9px] font-medium text-slate-500">{{ $step[1] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforelse
                </div>

                <div class="border-t border-[#e8ece7] p-4">
                    <div class="flex items-center justify-between text-[10px]">
                        <span class="text-slate-500">Combined probability*</span>
                        <span class="font-bold tabular text-slate-200">{{ $slipSelections->isNotEmpty() ? number_format($slipProbability, 1).'%' : '—' }}</span>
                    </div>
                    <p class="mt-1 text-[8px] text-slate-500">*Product of model probabilities; selections may be correlated.</p>

                    @if ($slipSelections->isNotEmpty())
                        @if ($bookmakers->isNotEmpty())
                            <form method="POST" action="{{ route('builder.store') }}" class="mt-3 space-y-1.5">
                                @csrf
                                @foreach ($bookmakers as $bookmaker)
                                    <button type="submit" name="bookmaker" value="{{ $bookmaker->slug }}" class="flex w-full items-center justify-between rounded-lg border border-[#d9ded7] px-3 py-2 text-left transition hover:border-[#1f7a4d] hover:bg-[#f5f8f4]">
                                        <span class="text-[10px] font-semibold text-slate-200">Create {{ $bookmaker->name }} slip</span>
                                        <i data-lucide="arrow-right" class="h-3 w-3 text-slate-500"></i>
                                    </button>
                                @endforeach
                            </form>
                        @else
                            <p class="mt-3 rounded-lg border border-amber-400/15 bg-amber-400/[0.05] px-3 py-2 text-[9px] leading-relaxed text-amber-100/75">No single bookmaker currently lists every pick in this slip. Remove an unsupported pick to create an automatic code.</p>
                        @endif
                        <a href="{{ route('builder.index') }}" class="mt-2 block text-center text-[9px] font-semibold text-slate-500 hover:text-slate-200">Open full builder</a>
                    @else
                        <p class="mt-3 text-[9px] leading-relaxed text-slate-500">Bookmaker slips can only be created once you add a selection. Betly never invents a booking code.</p>
                    @endif
                </div>
            </aside>
        </div>

        <a href="#bet-slip" class="fixed inset-x-4 bottom-4 z-40 flex items-center justify-between brand-band rounded-xl px-4 py-3 text-white shadow-lg lg:hidden">
            <span class="text-[11px] font-semibold">Bet slip</span>
            <span class="flex items-center gap-2 text-[10px] text-[#b9d1c1]" data-builder-sync="mobile-slip-count">{{ $slipSelections->count() }} selections <i data-lucide="arrow-down" class="h-3.5 w-3.5"></i></span>
        </a>
    </div>
@endsection
