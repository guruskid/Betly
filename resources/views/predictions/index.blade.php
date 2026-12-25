@extends('layouts.app')

@section('title', 'Football Predictions & Upcoming Match Probabilities | Betly')
@section('description', 'Browse upcoming football predictions with model probabilities, confidence ratings, recent form and bookmaker odds. Every call is transparent — never a guarantee.')

@php
    $itemList = \App\Support\SeoStructuredData::itemList(
        'Upcoming football predictions',
        $fixtures->getCollection()->values()->map(fn ($fixture): array => [
            'name' => $fixture->fixtureLabel().' prediction',
            'url' => route('predictions.show', $fixture),
        ])->all(),
    );
@endphp

@include('partials.meta', [
    'robots' => $robots ?? 'index, follow',
    'structuredData' => $itemList ?? [],
])

@php $freeMarkets = config('plans.free_markets', []); @endphp

@section('content')
    <div class="shell py-5">
        <div class="flex flex-wrap items-center justify-between gap-4 brand-band rounded-xl px-5 py-4">
            <div>
                <div class="flex items-center gap-2 text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">
                    <span>All upcoming fixtures</span>
                    <span class="h-3 w-px bg-white/15"></span>
                    <span>{{ number_format($fixtures->total()) }} matches</span>
                </div>
                <h1 class="mt-1 font-display text-[26px] font-bold tracking-[-0.03em] text-[#f7f5ee]">Predictions</h1>
                @if ($sampleFallback ?? false)
                    <p class="mt-1 text-[9px] font-semibold text-[#e4c98f]">No live fixtures for this sport yet — showing labelled sample data.</p>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('live.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-rose-400/30 px-3 py-1.5 text-[10px] font-semibold text-rose-200 hover:bg-rose-500/10">
                    <span class="h-1.5 w-1.5 rounded-full bg-rose-400"></span> Live scores
                </a>
                <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-white/20 px-3 py-1.5 text-[10px] font-semibold text-[#d7e8dc] hover:bg-white/10">
                    <i data-lucide="arrow-left" class="h-3 w-3"></i> Prediction desk
                </a>
            </div>
        </div>

        <x-sport-tabs :active="$activeSport ?? null" route="predictions.index" class="mt-3" />

        {{-- Filters --}}
        @include('partials.keystone-board')

        <form method="GET" action="{{ route('predictions.index') }}" data-ajax="true" class="surface mt-3 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-12">
            <input type="hidden" name="sport" value="{{ $activeSport ?? \App\Support\SportCatalog::default() }}">
            <div class="lg:col-span-4">
                <label class="label" for="q">Search</label>
                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-500"></i>
                    <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Team or league" class="input h-9 pl-9 text-xs">
                </div>
            </div>
            <div class="lg:col-span-2">
                <label class="label" for="league">League</label>
                <select id="league" name="league" class="select h-9 text-xs">
                    <option value="">All leagues</option>
                    @foreach ($leagues as $league)
                        <option value="{{ $league->id }}" @selected((string) ($filters['league'] ?? '') === (string) $league->id)>{{ $league->filterLabel() }} ({{ $league->matches_count }})</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="label" for="date">Date</label>
                <select id="date" name="date" class="select h-9 text-xs">
                    <option value="">All dates</option>
                    @foreach (['today' => 'Today', 'tomorrow' => 'Tomorrow', 'weekend' => 'Weekend'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['date'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="label" for="market">Market</label>
                <select id="market" name="market" class="select h-9 text-xs">
                    <option value="">All markets</option>
                    @foreach ($markets as $market)
                        <option value="{{ $market->code }}" @selected(($filters['market'] ?? '') === $market->code)>{{ $market->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-1">
                <label class="label" for="confidence">Confidence</label>
                <select id="confidence" name="confidence" class="select h-9 text-xs">
                    <option value="">Any</option>
                    @foreach (['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['confidence'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-1.5 lg:col-span-1">
                <button type="submit" class="btn-primary h-9 flex-1 px-2" aria-label="Apply filters"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
                @if (array_filter($filters))
                    <a href="{{ route('predictions.index') }}" class="grid h-9 w-9 place-items-center rounded-lg border border-[#dedacf] text-slate-500 hover:border-[#c9c4b7] hover:text-slate-200" aria-label="Clear filters"><i data-lucide="x" class="h-3.5 w-3.5"></i></a>
                @endif
            </div>
        </form>

        {{-- Feed --}}
        @if ($fixtures->isNotEmpty())
            <div class="surface mt-3 overflow-hidden">
                <div class="hidden grid-cols-[110px_minmax(0,1.25fr)_minmax(0,0.9fr)_110px_140px] gap-3 border-b border-[#e8ece7] bg-[#fafcf9] px-4 py-2.5 text-[8px] font-bold uppercase tracking-[0.1em] text-slate-500 md:grid">
                    <span>Kick-off</span>
                    <span>Match</span>
                    <span>{{ $marketFilterName ?? 'Model pick' }}</span>
                    <span class="text-right">Probability</span>
                    <span class="text-right">Actions</span>
                </div>

                <div class="divide-y divide-[#edf0eb]">
                    @foreach ($fixtures as $fixture)
                        @php
                            $pick = $marketFilter
                                ? $fixture->recommendedPredictions->first(fn ($item) => $item->market?->code === $marketFilter)
                                : $fixture->bestPrediction();
                            $marketCode = $pick?->market?->code;
                        @endphp
                        <div class="grid gap-2.5 px-4 py-3.5 transition hover:bg-[#fbfcfa] md:grid-cols-[110px_minmax(0,1.25fr)_minmax(0,0.9fr)_110px_140px] md:items-center md:gap-3">
                            <div class="flex items-center justify-between gap-2 md:block">
                                <p class="text-[11px] font-bold tabular text-slate-200">
                                    @include('partials.fixture-clock', ['fixture' => $fixture])
                                </p>
                                <a href="{{ route('leagues.show', $fixture->league) }}" class="block truncate text-[9px] text-slate-500 hover:text-[#1d7047] hover:underline">{{ $fixture->league->short_name }}</a>
                            </div>

                            <div class="flex items-center gap-2.5">
                                <div class="flex -space-x-1.5">
                                    <x-team-crest :team="$fixture->homeTeam" size="xs" />
                                    <x-team-crest :team="$fixture->awayTeam" size="xs" />
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-[12px] font-semibold text-slate-200"><a href="{{ route('teams.show', $fixture->homeTeam) }}" class="hover:text-white hover:underline">{{ $fixture->homeTeam->name }}</a> <span class="font-normal text-slate-500">vs</span> <a href="{{ route('teams.show', $fixture->awayTeam) }}" class="hover:text-white hover:underline">{{ $fixture->awayTeam->name }}</a></p>
                                    <p class="mt-0.5 flex items-center gap-1.5 text-[9px] text-slate-500">
                                        <span class="truncate">@if($fixture->venue) {{ $fixture->venue }} @else {{ $fixture->league->name }} @endif</span>
                                        @if ($fixture->has_analysis ?? false)
                                            <span class="inline-flex shrink-0 items-center gap-0.5 rounded-full bg-[#edf4ee] px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]" title="AI review available">
                                                <i data-lucide="sparkles" class="h-2 w-2"></i>AI
                                            </span>
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-2 md:block">
                                @if ($pick)
                                    <p class="truncate text-[11px] font-medium text-slate-300">{{ $pick->outcome_label }}</p>
                                    <p class="truncate text-[9px] text-slate-500">{{ $pick->market->name }}</p>
                                    @if ($pick->odds !== null)
                                        <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[8px] text-slate-500">
                                            <span>Odds <span class="font-mono font-semibold text-slate-300" title="Best bookmaker odds">{{ number_format((float) $pick->odds, 2) }}</span></span>
                                            @if ($pick->value_edge !== null)
                                                <span class="{{ (float) $pick->value_edge > 0 ? 'font-semibold text-[#1d7047]' : 'text-slate-500' }}" title="Model probability minus bookmaker implied probability">
                                                    {{ (float) $pick->value_edge > 0 ? '+' : '' }}{{ number_format((float) $pick->value_edge, 1) }}% edge
                                                </span>
                                            @endif
                                        </p>
                                    @endif
                                    @include('partials.prediction-quality', ['quality' => $qualityByFixture[$fixture->id], 'compact' => true])
                                @elseif ($fixture->has_premium_pick ?? false)
                                    <p class="text-[10px] font-semibold text-[#1d7047]">Premium pick available</p>
                                    <p class="text-[9px] text-slate-500">Unlock Pro to see the model's call.</p>
                                @elseif (($qualityByFixture[$fixture->id]['sample_size']['coverage_percent'] ?? 0) <= 0)
                                    <p class="text-[10px] text-slate-500">Not enough match data</p>
                                    <p class="text-[9px] text-slate-500">No completed matches for these teams yet.</p>
                                @elseif ($fixture->predictions_exists ?? false)
                                    <p class="text-[10px] text-slate-500">Insufficient data</p>
                                    <p class="text-[9px] text-slate-500">Probabilities are withheld until real form is available.</p>
                                @else
                                    <p class="text-[10px] text-slate-500">Analysis pending</p>
                                @endif
                            </div>

                            <div class="flex items-center justify-between gap-2 md:block md:text-right">
                                @if ($pick)
                                    <p class="text-[13px] font-bold tabular text-[#1d7047]">{{ number_format((float) $pick->probability, 1) }}%</p>
                                    <div class="mt-1 h-1 w-full max-w-[90px] overflow-hidden rounded-full bg-[#edf0eb] md:ml-auto">
                                        <div class="h-full rounded-full {{ $pick->confidence->barClasses() }}" style="width: {{ min(100, (float) $pick->probability) }}%"></div>
                                    </div>
                                    <p class="mt-1 text-[8px] font-semibold uppercase tracking-[0.06em] text-slate-500">{{ $pick->confidence->label() }}</p>
                                @else
                                    <span class="text-[9px] text-slate-500">—</span>
                                @endif
                            </div>

                            <div class="prediction-row-actions flex items-center justify-between gap-2 md:justify-end">
                                <a href="{{ route('predictions.show', $fixture) }}" class="text-[10px] font-semibold text-[#1d7047] hover:underline">View</a>
                                @if ($pick && $fixture->isPredictionOpen())
                                    @if (! $accountHasPremium && ! in_array($pick->market->code, $freeMarkets, true))
                                        <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 rounded-md border border-[#d9ded7] bg-[#f7f7f2] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]" title="Unlock this market">
                                            <i data-lucide="lock" class="h-2.5 w-2.5"></i> Pro
                                        </a>
                                    @elseif (in_array($pick->id, $slipIds ?? [], true))
                                        <span class="inline-flex items-center gap-1 rounded-md border border-[#cfe0d4] bg-[#edf4ee] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]" title="{{ $pick->outcome_label }} is in your slip">
                                            <i data-lucide="check" class="h-2.5 w-2.5"></i> Added
                                        </span>
                                    @elseif (! $pick->isDirectlyBookable($fixture))
                                        <span class="inline-flex items-center gap-1 rounded-md border border-[#e3e8e2] bg-[#fbfcfa] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-slate-500" title="No enabled bookmaker currently lists this fixture and market for a direct code">
                                            {{ $fixture->isWithinBookmakerListingWindow() ? 'Unavailable' : 'Listed later' }}
                                        </span>
                                    @else
                                        <form method="POST" action="{{ route('builder.add', $pick) }}" data-builder-add>
                                            @csrf
                                            <button type="submit" class="inline-flex items-center gap-1 rounded-md border border-[#cfe0d4] bg-[#f5faf6] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047] transition hover:border-[#1f7a4d] hover:bg-[#e9f3ec]" title="Add {{ $pick->outcome_label }} to slip">
                                                <i data-lucide="plus" class="h-2.5 w-2.5"></i> Add
                                            </button>
                                        </form>
                                    @endif
                                @elseif (($fixture->has_premium_pick ?? false) && $fixture->isPredictionOpen())
                                    <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 rounded-md border border-[#d9ded7] bg-[#f7f7f2] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]" title="Unlock this market">
                                        <i data-lucide="lock" class="h-2.5 w-2.5"></i> Pro
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{ $fixtures->links() }}
        @else
            <x-empty-state class="mt-3" icon="search" title="No predictions match those filters" description="Try a wider date window, another league or clearing the market filter." action-label="Clear filters" :action-url="route('predictions.index')" />
        @endif
    </div>
@endsection
