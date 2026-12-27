@extends('layouts.app')

@section('title', $fixture->fixtureLabel().' prediction & analysis — Betly')
@section('description', 'AI football prediction for '.$fixture->fixtureLabel().' in '.$fixture->league->name.' on '.$fixture->kickoff_at->format('D j M Y').': model probabilities, recent form, head-to-head and market analysis.')

@include('partials.meta', [
    'canonicalUrl' => route('predictions.show', $fixture),
    'robots' => $robots ?? 'index, follow',
    'socialImage' => $fixture->homeTeam->logo_url ? (str_starts_with($fixture->homeTeam->logo_url, 'http') ? $fixture->homeTeam->logo_url : asset($fixture->homeTeam->logo_url)) : asset('favicon.svg'),
    'metaType' => 'article',
    'structuredData' => [
        \App\Support\EventStructuredData::forFixture($fixture),
        \App\Support\SeoStructuredData::breadcrumbs([
            ['name' => 'Prediction desk', 'url' => route('home')],
            ['name' => 'Predictions', 'url' => route('predictions.index')],
            ['name' => $fixture->fixtureLabel(), 'url' => route('predictions.show', $fixture)],
        ]),
    ],
])

@php
    $selectedIds = (array) session('builder.selections', []);
    $fixtureInSlip = $fixture->predictions->contains(fn ($prediction) => in_array($prediction->id, $selectedIds, true));
    $freeMarkets = config('plans.free_markets', []);
    $bestLocked = $bestPrediction && ! $accountHasPremium && ! in_array($bestPrediction->market->code, $freeMarkets, true);
    $categories = \App\Support\MarketUi::categories();
    $statsByTeam = $fixture->statistics->keyBy('team_id');
    $homeStats = $statsByTeam[$fixture->home_team_id] ?? null;
    $awayStats = $statsByTeam[$fixture->away_team_id] ?? null;

    $resultChart = $chartData['result'] ? [
        'type' => 'doughnut',
        'data' => [
            'labels' => $chartData['result']['labels'],
            'datasets' => [[
                'data' => $chartData['result']['values'],
                'backgroundColor' => ['#2e8b5a', '#b18a3d', '#7c8f8a'],
                'borderColor' => '#ffffff',
                'borderWidth' => 3,
                'hoverOffset' => 4,
            ]],
        ],
        'options' => ['cutout' => '72%', 'plugins' => ['legend' => ['position' => 'bottom']]],
    ] : null;
@endphp

@section('content')
    <div class="shell py-6">
        <nav class="mb-3 flex items-center gap-2 text-[10px] text-slate-500">
            <a href="{{ route('home') }}" class="hover:text-slate-200">Prediction desk</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <a href="{{ route('predictions.index') }}" class="hover:text-slate-200">Predictions</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <span class="truncate text-slate-300">{{ $fixture->fixtureLabel() }}</span>
        </nav>

        {{-- Match header --}}
        <section class="prediction-detail-header overflow-hidden brand-band rounded-xl text-[#f7f5ee]">
            <div class="grid gap-5 p-5 lg:grid-cols-[1fr_300px] lg:gap-8 lg:p-6">
                <div>
                    <div class="flex flex-wrap items-center gap-2 text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">
                        <a href="{{ route('leagues.show', $fixture->league) }}" class="hover:text-[#f7f5ee] hover:underline">{{ $fixture->league->name }}</a>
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

                    <div class="prediction-detail-team-row mt-5 grid grid-cols-[1fr_auto_1fr] items-center gap-3 sm:gap-5">
                        <div class="flex min-w-0 items-center gap-3">
                            <x-team-crest :team="$fixture->homeTeam" size="lg" />
                            <div class="min-w-0">
                                <a href="{{ route('teams.show', $fixture->homeTeam) }}" class="block truncate text-[15px] font-bold text-[#f7f5ee] hover:underline sm:text-lg">{{ $fixture->homeTeam->name }}</a>
                                <p class="mt-0.5 text-[9px] text-[#9ebbaa]">
                                    @if (isset($standings[$fixture->home_team_id]))
                                        {{ $standings[$fixture->home_team_id]->position }}{{ match($standings[$fixture->home_team_id]->position) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' } }} in league
                                    @else
                                        Home
                                    @endif
                                </p>
                            </div>
                        </div>

                        <div class="text-center">
                            @if ($fixture->scoreline())
                                <p class="font-display text-3xl font-bold tabular text-[#f7f5ee]">{{ $fixture->scoreline() }}</p>
                                @if ($fixture->status->isLive() || $fixture->status->isFinished())
                                    <p class="mt-0.5 text-[9px] font-semibold">
                                        @include('partials.fixture-clock', ['fixture' => $fixture, 'withCountdown' => false])
                                    </p>
                                @elseif ($fixture->ht_home_score !== null)
                                    <p class="mt-0.5 text-[9px] text-[#9ebbaa]">HT {{ $fixture->ht_home_score }}–{{ $fixture->ht_away_score }}</p>
                                @endif
                            @else
                                <p class="text-sm font-bold tabular text-[#f7f5ee]">
                                    @include('partials.fixture-clock', ['fixture' => $fixture, 'dateFormat' => 'H:i', 'withCountdown' => false])
                                </p>
                                <p class="mt-0.5 text-[8px] uppercase tracking-[0.08em] text-[#9ebbaa]">{{ $fixture->status->label() }}</p>
                            @endif
                        </div>

                        <div class="flex min-w-0 items-center justify-end gap-3 text-right">
                            <div class="min-w-0">
                                <a href="{{ route('teams.show', $fixture->awayTeam) }}" class="block truncate text-[15px] font-bold text-[#f7f5ee] hover:underline sm:text-lg">{{ $fixture->awayTeam->name }}</a>
                                <p class="mt-0.5 text-[9px] text-[#9ebbaa]">
                                    @if (isset($standings[$fixture->away_team_id]))
                                        {{ $standings[$fixture->away_team_id]->position }}{{ match($standings[$fixture->away_team_id]->position) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' } }} in league
                                    @else
                                        Away
                                    @endif
                                </p>
                            </div>
                            <x-team-crest :team="$fixture->awayTeam" size="lg" />
                        </div>
                    </div>
                </div>

                <div class="border-t border-white/10 pt-4 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
                    @if ($bestPrediction)
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-[9px] font-bold uppercase tracking-[0.1em] text-[#9ebbaa]">Model call</p>
                                <p class="mt-1 flex items-center gap-1.5 text-[10px] text-[#9ebbaa]">
                                    <span>{{ $bestPrediction->market->name }}</span>
                                    <x-market-help :market="$bestPrediction->market" />
                                </p>
                            </div>
                            <span class="text-[9px] font-semibold uppercase tracking-[0.06em] {{ $bestPrediction->confidence === \App\Enums\PredictionConfidence::High ? 'text-[#c7e2d0]' : 'text-[#e4c98f]' }}">{{ $bestPrediction->confidence->label() }}</span>
                        </div>
                        <p class="mt-2 text-lg font-bold text-[#f7f5ee]">{{ $bestPrediction->outcome_label }}</p>
                        <div class="mt-2 flex items-end justify-between gap-3">
                            <p class="font-display text-3xl font-bold tabular text-[#c7e2d0]">{{ number_format((float) $bestPrediction->probability, 1) }}<span class="text-sm">%</span></p>
                            @if ($fixture->isPredictionOpen())
                                @if ($bestLocked)
                                    <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 rounded-lg bg-[#f7f7f2] px-3 py-1.5 text-[10px] font-bold text-[#103d2a] transition hover:bg-white"><i data-lucide="lock" class="h-3 w-3"></i> Unlock</a>
                                @elseif ($fixtureInSlip)
                                    <span class="inline-flex items-center gap-1 rounded-lg bg-[#f7f7f2] px-3 py-1.5 text-[10px] font-bold text-[#103d2a]"><i data-lucide="check" class="h-3 w-3"></i> In slip</span>
                                @elseif (! $bestPrediction->isDirectlyBookable($fixture))
                                    <span class="inline-flex items-center gap-1 rounded-lg bg-[#f7f7f2] px-3 py-1.5 text-[10px] font-bold text-[#103d2a]"><i data-lucide="clock" class="h-3 w-3"></i> {{ $fixture->isWithinBookmakerListingWindow() ? 'Unavailable' : 'Listed later' }}</span>
                                @else
                                    <form method="POST" action="{{ route('builder.add', $bestPrediction) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center gap-1 rounded-lg bg-[#f7f7f2] px-3 py-1.5 text-[10px] font-bold text-[#103d2a] transition hover:bg-white"><i data-lucide="plus" class="h-3 w-3"></i> Add</button>
                                    </form>
                                @endif
                            @endif
                        </div>
                        <div class="mt-2 h-[3px] overflow-hidden rounded-full bg-white/15">
                            <div class="h-full rounded-full bg-[#9dbfa6]" style="width: {{ min(100, (float) $bestPrediction->probability) }}%"></div>
                        </div>
                        @if ($bestPrediction->odds !== null)
                            <p class="mt-2 flex flex-wrap items-center gap-1.5 text-[9px] text-[#9ebbaa]">
                                <span>Best odds <span class="font-mono font-semibold text-[#f7f5ee]" title="Best bookmaker odds">{{ number_format((float) $bestPrediction->odds, 2) }}</span></span>
                                @if ($bestPrediction->value_edge !== null)
                                    <span class="{{ (float) $bestPrediction->value_edge > 0 ? 'font-semibold text-[#c7e2d0]' : 'text-[#9ebbaa]' }}" title="Model probability minus bookmaker implied probability">
                                        {{ (float) $bestPrediction->value_edge > 0 ? '+' : '' }}{{ number_format((float) $bestPrediction->value_edge, 1) }}% edge
                                    </span>
                                @endif
                            </p>
                        @endif
                        <p class="mt-2 line-clamp-2 text-[10px] leading-relaxed text-[#b4ccbc]">{{ $bestPrediction->explanation }}</p>
                    @elseif ($insufficientData)
                        <p class="text-[9px] font-bold uppercase tracking-[0.1em] text-[#9ebbaa]">Model</p>
                        <p class="mt-2 text-sm font-semibold text-[#f7f5ee]">Insufficient data</p>
                        <p class="mt-1 text-[10px] leading-relaxed text-[#9ebbaa]">No completed matches in the dataset for these teams, so no model call is published.</p>
                    @else
                        <p class="text-[9px] font-bold uppercase tracking-[0.1em] text-[#9ebbaa]">Model</p>
                        <p class="mt-2 text-sm font-semibold text-[#f7f5ee]">Analysis pending</p>
                        <p class="mt-1 text-[10px] leading-relaxed text-[#9ebbaa]">Markets appear when the engine has enough data.</p>
                    @endif
                </div>
            </div>

            <div class="mobile-actions flex flex-wrap items-center gap-2 border-t border-white/10 px-5 py-3 lg:px-6">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 px-3 py-1.5 text-[10px] font-semibold text-[#f7f5ee] transition hover:bg-white/10"
                    data-share-title="{{ $fixture->fixtureLabel() }} prediction"
                    data-share-prediction
                    data-share-text="@if($bestPrediction && ! $bestLocked){{ $bestPrediction->outcome_label }} · {{ number_format((float) $bestPrediction->probability, 1) }}% model probability on Betly.@else Prediction analysis for {{ $fixture->fixtureLabel() }} on Betly.@endif"
                    data-share-url="{{ route('predictions.show', $fixture) }}"
                    aria-label="Share prediction analysis"
                ><i data-lucide="share-2" class="h-3 w-3"></i> Share</button>
                @if ($bestPrediction && $fixture->isPredictionOpen() && ! $fixtureInSlip && ! $bestLocked && $bestPrediction->isDirectlyBookable($fixture))
                    <form method="POST" action="{{ route('builder.add', $bestPrediction) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 px-3 py-1.5 text-[10px] font-semibold text-[#f7f5ee] transition hover:bg-white/10"><i data-lucide="layers" class="h-3 w-3"></i> Add best pick</button>
                    </form>
                @elseif ($bestPrediction && $fixture->isPredictionOpen() && ! $fixtureInSlip && ! $bestLocked)
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 px-3 py-1.5 text-[10px] font-semibold text-[#9ebbaa]"><i data-lucide="clock" class="h-3 w-3"></i> {{ $fixture->isWithinBookmakerListingWindow() ? 'Not available for direct code' : 'Listed closer to kick-off' }}</span>
                @elseif ($bestLocked)
                    <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 px-3 py-1.5 text-[10px] font-semibold text-[#f7f5ee] transition hover:bg-white/10"><i data-lucide="lock" class="h-3 w-3"></i> Unlock with Pro</a>
                @endif
                @auth
                    <form method="POST" action="{{ route('watchlist.toggle', $fixture) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 px-3 py-1.5 text-[10px] font-semibold text-[#f7f5ee] transition hover:bg-white/10">
                            <i data-lucide="{{ $isWatched ? 'eye-off' : 'eye' }}" class="h-3 w-3"></i>
                            {{ $isWatched ? 'Unwatch' : 'Watch' }}
                        </button>
                    </form>
                    @if ($bestPrediction)
                    <form method="POST" action="{{ route('dashboard.saved.store', $bestPrediction) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 px-3 py-1.5 text-[10px] font-semibold text-[#f7f5ee] transition hover:bg-white/10"><i data-lucide="bookmark" class="h-3 w-3"></i> Save</button>
                    </form>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 px-3 py-1.5 text-[10px] font-semibold text-[#f7f5ee] transition hover:bg-white/10"><i data-lucide="bookmark" class="h-3 w-3"></i> Sign in to save</a>
                @endauth
                <a href="{{ route('builder.index') }}" class="ml-auto inline-flex items-center gap-1.5 text-[10px] font-semibold text-[#c7e2d0] hover:text-white">Open bet slip <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
            </div>
        </section>

        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
            {{-- Market board --}}
            <div class="surface p-4 sm:p-5">
                @if ($predictionsByMarket->isNotEmpty())
                    <div class="flex items-center justify-between gap-3 border-b border-[#e8ece7] pb-3">
                        <div>
                            <h2 class="font-display text-lg font-bold text-slate-100">Market probabilities</h2>
                            <p class="mt-0.5 text-[10px] text-slate-500">All supported markets from the same goal distribution.</p>
                            @if (! $predictionsByMarket->contains(fn ($group) => $group->contains(fn ($prediction) => $prediction->odds !== null)))
                                <p class="mt-0.5 text-[9px] text-slate-500">Bookmaker odds are not listed for this match.</p>
                            @endif
                        </div>
                        @if ($bestPrediction)
                            <span class="text-[9px] uppercase tracking-[0.05em] text-slate-500">{{ $bestPrediction->model_version }}</span>
                        @endif
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @foreach ($predictionsByMarket as $group)
                            @php
                                $market = $group->first()->market;
                                $top = $group->sortByDesc('probability')->first();
                                $outcomes = $group->sortByDesc('probability');
                            @endphp
                            @php $marketLocked = ! $accountHasPremium && ! in_array($market->code, $freeMarkets, true); @endphp
                            @php $marketBookable = $top->isDirectlyBookable($fixture); @endphp
                            @if ($marketLocked)
                                <div class="overflow-hidden rounded-lg border border-[#e3e6df] bg-[#fbfcfa]">
                                    <div class="flex items-center justify-between gap-2 border-b border-[#eef1ec] px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="flex items-center gap-1.5 truncate text-[10px] font-bold uppercase tracking-[0.06em] text-slate-500">
                                                <span class="truncate">{{ $market->name }}</span>
                                                <x-market-help :market="$market" />
                                            </p>
                                            <p class="text-[8px] uppercase tracking-[0.04em] text-slate-500">{{ $categories[$market->category] ?? $market->category }}</p>
                                        </div>
                                        <span class="rounded-full bg-[#edf4ee] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">Pro</span>
                                    </div>
                                    <div class="relative px-3 py-2">
                                        <div class="flex items-center gap-2 blur-[3px] select-none">
                                            <p class="min-w-0 flex-1 truncate text-[10px] font-semibold text-slate-300">{{ $top->outcome_label }}</p>
                                            <span class="text-[10px] font-semibold tabular text-slate-400">{{ number_format((float) $top->probability, 1) }}%</span>
                                        </div>
                                        <a href="{{ route('pricing') }}" class="absolute inset-0 flex items-center justify-center gap-1.5 bg-[#fbfcfa]/55 text-[8px] font-bold uppercase tracking-[0.05em] text-[#1d7047] hover:bg-[#fbfcfa]/35"><i data-lucide="lock" class="h-2.5 w-2.5"></i> Unlock</a>
                                    </div>
                                </div>
                            @else
                                <div class="overflow-hidden rounded-lg border border-[#e8ece7]">
                                    <div class="flex items-center justify-between gap-2 border-b border-[#eef1ec] bg-[#fafcf9] px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="flex items-center gap-1.5 truncate text-[10px] font-bold uppercase tracking-[0.06em] text-slate-500">
                                                <span class="truncate">{{ $market->name }}</span>
                                                <x-market-help :market="$market" />
                                            </p>
                                            <p class="text-[8px] uppercase tracking-[0.04em] text-slate-500">{{ $categories[$market->category] ?? $market->category }}</p>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            @unless ($group->contains(fn ($prediction): bool => $prediction->is_recommended))
                                                <span class="rounded-full border border-[#e3e8e2] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.05em] text-slate-500">No strong call</span>
                                            @endunless
                                            @if (! $fixtureInSlip && $fixture->isPredictionOpen() && $marketBookable)
                                                <form method="POST" action="{{ route('builder.add', $top) }}">
                                                    @csrf
                                                    <button type="submit" class="inline-flex items-center gap-1 rounded-md border border-[#cfe0d4] bg-[#f3f8f4] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047] transition hover:border-[#1f7a4d] hover:bg-[#e9f3ec]" title="Add {{ $top->outcome_label }} to slip">
                                                        <i data-lucide="plus" class="h-2.5 w-2.5"></i> Add
                                                    </button>
                                                </form>
                                            @elseif (! $fixtureInSlip && $fixture->isPredictionOpen() && ! $marketBookable)
                                                <span class="rounded-full border border-[#e3e8e2] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.05em] text-slate-500" title="No enabled bookmaker currently lists this fixture and market for an automatic code">{{ $fixture->isWithinBookmakerListingWindow() ? 'Not available' : 'Listed closer to kick-off' }}</span>
                                            @elseif ($fixtureInSlip)
                                                <span class="text-[8px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">In slip</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="divide-y divide-[#f1f4ef]">
                                        @foreach ($outcomes as $outcome)
                                            <div class="flex items-center gap-2 px-3 py-1.5">
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-[10px] {{ $outcome->is_recommended ? 'font-semibold text-slate-200' : 'text-slate-500' }}">{{ $outcome->outcome_label }}</p>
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
                                                <span class="w-9 text-right text-[10px] font-semibold tabular {{ $outcome->is_recommended ? 'text-[#1d7047]' : 'text-slate-500' }}">{{ number_format((float) $outcome->probability, 1) }}%</span>
                                                <div class="h-1 w-8 overflow-hidden rounded-full bg-[#edf0eb]">
                                                    <div class="h-full rounded-full {{ $outcome->confidence->barClasses() }}" style="width: {{ min(100, (float) $outcome->probability) }}%"></div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @elseif ($insufficientData)
                    <x-empty-state class="mt-4 border-0 bg-transparent" icon="database" title="Not enough match history" description="Neither side has a completed match in the dataset before this kick-off. Probabilities would be a league-average guess, so the model call is withheld until real form is available." />
                @else
                    <x-empty-state class="mt-4 border-0 bg-transparent" icon="brain" title="Predictions are being prepared" description="The model has not published this fixture yet. Check back shortly." />
                    @if (auth()->user()?->isAdmin())
                        <form method="POST" action="{{ route('admin.fixtures.generate', $fixture) }}" class="mt-2 text-center">
                            @csrf
                            <button type="submit" class="btn-secondary btn-sm"><i data-lucide="refresh-cw" class="h-3 w-3"></i> Generate analysis</button>
                        </form>
                    @endif
                @endif
            </div>

            {{-- Side rail --}}
            <aside class="space-y-4">
                @include('partials.prediction-quality', ['quality' => $quality])

                @if ($analysis)
                    @php
                        $review = $analysis->payload['analysis'] ?? [];
                        $reviewTeams = $review['team_analysis'] ?? [];
                        $reviewMarkets = $review['market_analysis'] ?? [];
                        $reviewMissing = $review['data_quality']['missing_information'] ?? [];
                        $reviewDisagreement = array_slice($review['model_disagreement'] ?? [], 0, 2);
                        $reviewRisks = array_slice($review['risks'] ?? [], 0, 2);
                    @endphp
                    <div class="surface p-4">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="font-display text-base font-bold text-slate-100">AI review</h2>
                            <span class="rounded-full border border-[#d7e5da] bg-[#f1f7f2] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.05em] text-[#1d7047]">
                                {{ $analysis->source === 'qwen' ? 'Qwen3' : 'Deterministic' }}
                            </span>
                        </div>
                        @if ($analysis->recommended_review)
                            <p class="mt-2 inline-flex items-center gap-1 rounded-full bg-[#f6efdf] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.05em] text-amber-700">
                                <i data-lucide="flag" class="h-2.5 w-2.5"></i> Manual review recommended
                            </p>
                        @endif
                        <p class="mt-2 text-[11px] leading-relaxed text-slate-400">{{ $analysis->summary }}</p>

                        @if (($reviewTeams['home'] ?? '') !== '' || ($reviewTeams['away'] ?? '') !== '')
                            <div class="mt-3 space-y-2 border-t border-[#f1f4ef] pt-2">
                                @if (($reviewTeams['home'] ?? '') !== '')
                                    <p class="text-[10px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">{{ $fixture->homeTeam->short_name ?: $fixture->homeTeam->name }}:</span> {{ $reviewTeams['home'] }}</p>
                                @endif
                                @if (($reviewTeams['away'] ?? '') !== '')
                                    <p class="text-[10px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">{{ $fixture->awayTeam->short_name ?: $fixture->awayTeam->name }}:</span> {{ $reviewTeams['away'] }}</p>
                                @endif
                            </div>
                        @endif

                        @if ($reviewMarkets !== [])
                            <div class="mt-3 space-y-1.5 border-t border-[#f1f4ef] pt-2">
                                @foreach (array_slice($reviewMarkets, 0, 2) as $note)
                                    <p class="text-[10px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">{{ $note['market_name'] ?? $note['market_code'] }}:</span> {{ $note['assessment'] }}</p>
                                @endforeach
                            </div>
                        @endif

                        @if ($reviewDisagreement !== [])
                            <div class="mt-3 space-y-1.5 border-t border-[#f1f4ef] pt-2">
                                @foreach ($reviewDisagreement as $item)
                                    <p class="text-[10px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">Models differ:</span> {{ $item }}</p>
                                @endforeach
                            </div>
                        @endif

                        @if ($reviewRisks !== [])
                            <div class="mt-3 space-y-1.5 border-t border-[#f1f4ef] pt-2">
                                @foreach ($reviewRisks as $item)
                                    <p class="text-[10px] leading-relaxed text-slate-500"><span class="font-semibold text-slate-300">Watch:</span> {{ $item }}</p>
                                @endforeach
                            </div>
                        @endif

                        @if ($reviewMissing !== [])
                            <p class="mt-2 text-[9px] leading-relaxed text-slate-500">Missing: {{ implode(', ', array_slice($reviewMissing, 0, 3)) }}</p>
                        @endif

                        <p class="mt-3 text-[8px] uppercase tracking-[0.05em] text-slate-600">AI review of model output · not a separate prediction</p>
                    </div>
                @elseif ($analysisPending)
                    <div class="surface p-4">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="font-display text-base font-bold text-slate-100">AI review</h2>
                            <span class="rounded-full border border-[#e3e8e2] bg-[#f7f9f6] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.05em] text-slate-500">Preparing</span>
                        </div>
                        <p class="mt-2 text-[10px] leading-relaxed text-slate-500">The AI review for this match is queued and being prepared in the background. Probabilities above come from the mathematical model.</p>
                        <p class="mt-3 text-[8px] uppercase tracking-[0.05em] text-slate-600">AI review of model output · not a separate prediction</p>
                    </div>
                @endif

                @if ($resultChart)
                    <div class="surface p-4">
                        <div class="flex items-center justify-between">
                            <h2 class="font-display text-base font-bold text-slate-100">Result probability</h2>
                            <span class="text-[9px] uppercase tracking-[0.05em] text-slate-500">1X2</span>
                        </div>
                        <div class="mt-2 h-44"><canvas data-chart="{{ json_encode($resultChart) }}" aria-label="Result probability chart"></canvas></div>
                    </div>
                @endif

                <div class="surface p-4">
                    <h2 class="font-display text-base font-bold text-slate-100">Recent form</h2>
                    <div class="mt-3 space-y-4">
                        @foreach ([['team' => $fixture->homeTeam, 'form' => $homeForm, 'label' => 'Home'], ['team' => $fixture->awayTeam, 'form' => $awayForm, 'label' => 'Away']] as $row)
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <x-team-crest :team="$row['team']" size="xs" />
                                        <span class="truncate text-[11px] font-semibold text-slate-200">{{ $row['team']->short_name ?: $row['team']->name }}</span>
                                    </div>
                                    <span class="text-[8px] uppercase tracking-[0.06em] text-slate-500">{{ $row['label'] }}</span>
                                </div>
                                <div class="mt-1.5 flex gap-1">
                                    @forelse ($row['form'] as $form)
                                        <span class="grid h-5 w-5 place-items-center rounded text-[8px] font-bold {{ $form->result === 'W' ? 'bg-[#e6f1e9] text-[#1d7047]' : ($form->result === 'D' ? 'bg-[#f6efdf] text-amber-300' : 'bg-[#f8e7e7] text-rose-300') }}">{{ $form->result }}</span>
                                    @empty
                                        <span class="text-[9px] text-slate-500">No recent results</span>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="surface p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-base font-bold text-slate-100">Head-to-head</h2>
                        <span class="text-[9px] text-slate-500">{{ $headToHead->count() }} meetings</span>
                    </div>
                    <div class="mt-2 divide-y divide-[#f1f4ef]">
                        @forelse ($headToHead as $meeting)
                            <div class="flex items-center gap-2 py-2">
                                <span class="w-11 shrink-0 text-[8px] text-slate-500">{{ $meeting->kickoff_at->format('d M y') }}</span>
                                <span class="min-w-0 flex-1 truncate text-[9px] text-slate-400">{{ $meeting->homeTeam->short_name ?: $meeting->homeTeam->name }}</span>
                                <span class="rounded bg-[#f5f7f4] px-1.5 py-0.5 text-[9px] font-bold tabular text-slate-200">{{ $meeting->home_score }}–{{ $meeting->away_score }}</span>
                                <span class="min-w-0 flex-1 truncate text-right text-[9px] text-slate-400">{{ $meeting->awayTeam->short_name ?: $meeting->awayTeam->name }}</span>
                            </div>
                        @empty
                            <p class="py-5 text-center text-[9px] text-slate-500">No previous meetings in the dataset.</p>
                        @endforelse
                    </div>

                    {{-- Each club's last completed match before this one. --}}
                    <div class="mt-3 border-t border-[#e8ece7] pt-2.5">
                        <p class="text-[8px] font-bold uppercase tracking-[0.1em] text-slate-500">Last match played</p>
                        <div class="mt-1.5 space-y-2">
                            @foreach ([['side' => 'Home', 'team' => $fixture->homeTeam, 'match' => $previousMatches['home'] ?? null], ['side' => 'Away', 'team' => $fixture->awayTeam, 'match' => $previousMatches['away'] ?? null]] as $row)
                                @php
                                    $previous = $row['match'];
                                    $result = $previous?->resultFor($row['team']->id);
                                @endphp
                                <div class="flex items-center gap-2">
                                    <x-team-crest :team="$row['team']" size="xs" />
                                    @if ($previous)
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-[9px] font-semibold text-slate-300">
                                                {{ $previous->homeTeam->short_name ?: $previous->homeTeam->name }}
                                                <span class="font-normal text-slate-500">vs</span>
                                                {{ $previous->awayTeam->short_name ?: $previous->awayTeam->name }}
                                            </p>
                                            <p class="text-[8px] text-slate-500">{{ $previous->kickoff_at->format('d M Y') }} · {{ $row['side'] }} team</p>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-1.5">
                                            <span class="rounded bg-[#f5f7f4] px-1.5 py-0.5 text-[9px] font-bold tabular text-slate-200">{{ $previous->home_score }}–{{ $previous->away_score }}</span>
                                            <span class="grid h-5 w-5 place-items-center rounded text-[8px] font-bold {{ $result === 'W' ? 'bg-[#e6f1e9] text-[#1d7047]' : ($result === 'D' ? 'bg-[#f6efdf] text-amber-300' : 'bg-[#f8e7e7] text-rose-300') }}">{{ $result }}</span>
                                        </div>
                                    @else
                                        <p class="text-[9px] text-slate-500">No completed match in the dataset</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                @if ($homeStats || $awayStats)
                    <div class="surface p-4">
                        <h2 class="font-display text-base font-bold text-slate-100">Match stats</h2>
                        <div class="mt-3 space-y-2">
                            @foreach ([
                                ['Possession', $homeStats?->possession, $awayStats?->possession, '%'],
                                ['Shots', $homeStats?->shots, $awayStats?->shots, ''],
                                ['On target', $homeStats?->shots_on_target, $awayStats?->shots_on_target, ''],
                                ['Corners', $homeStats?->corners, $awayStats?->corners, ''],
                                ['xG', $homeStats?->xg, $awayStats?->xg, ''],
                            ] as [$label, $homeValue, $awayValue, $suffix])
                                @if ($homeValue !== null || $awayValue !== null)
                                    <div class="flex items-center justify-between text-[9px]">
                                        <span class="w-9 font-semibold text-slate-200">{{ $homeValue !== null ? $homeValue.$suffix : '—' }}</span>
                                        <span class="uppercase tracking-[0.06em] text-slate-500">{{ $label }}</span>
                                        <span class="w-9 text-right font-semibold text-slate-200">{{ $awayValue !== null ? $awayValue.$suffix : '—' }}</span>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($valuePredictions->isNotEmpty() && $accountHasPremium)
                    <div class="surface p-4">
                        <div class="flex items-center justify-between">
                            <h2 class="font-display text-base font-bold text-slate-100">Value</h2>
                            <span class="text-[8px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">Odds edge</span>
                        </div>
                        <div class="mt-2 space-y-2">
                            @foreach ($valuePredictions as $value)
                                <div class="flex items-center justify-between gap-2 rounded-lg bg-[#fafcf9] px-2.5 py-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-[9px] font-semibold text-slate-200">{{ $value->outcome_label }}</p>
                                        <p class="text-[8px] text-slate-500">{{ $value->market->name }}</p>
                                    </div>
                                    <span class="text-[10px] font-bold text-[#1d7047]">+{{ number_format((float) $value->value_edge, 1) }}%</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if (! $accountHasPremium)
                    <div class="rounded-xl border border-[#dce7dd] bg-[#edf4ee] p-4">
                        <p class="text-[9px] font-bold uppercase tracking-[0.08em] text-[#1d7047]">Pro access</p>
                        <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">Unlock every market, value indicators and a 20-selection slip from ₦5,000/week.</p>
                        <a href="{{ route('pricing') }}" class="mt-2 inline-flex items-center gap-1 text-[9px] font-semibold text-[#1d7047] hover:underline">Compare plans <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                    </div>
                @endif

                <div class="rounded-xl border border-[#e2caca] bg-[#fbf4f4] p-4">
                    <p class="text-[9px] font-bold uppercase tracking-[0.08em] text-rose-300">18+ Play responsibly</p>
                    <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">Probabilities are estimates, not guarantees. Never stake money you cannot afford to lose.</p>
                    <a href="{{ route('responsible-gambling') }}" class="mt-2 inline-flex items-center gap-1 text-[9px] font-semibold text-rose-300 hover:underline">Support resources <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                </div>
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-share-prediction]');
            if (!button) return;

            const payload = {
                title: button.dataset.shareTitle,
                text: button.dataset.shareText,
                url: button.dataset.shareUrl,
            };

            try {
                if (navigator.share) {
                    await navigator.share(payload);
                } else if (navigator.clipboard) {
                    await navigator.clipboard.writeText(`${payload.title}\n${payload.text}\n${payload.url}`);
                    const original = button.innerHTML;
                    button.textContent = 'Copied';
                    window.setTimeout(() => { button.innerHTML = original; }, 1800);
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    button.title = payload.url;
                }
            }
        });
    </script>
@endpush
