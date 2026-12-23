@extends('layouts.app')

@section('title', 'Football Prediction Results & Model Accuracy Record | Betly')
@section('description', 'Settled results for Betly football predictions and the retrospective model record, with clearly labelled backtests and transparent accuracy history.')

@include('partials.meta')

@section('content')
    <div class="shell py-5">
        <div class="flex flex-wrap items-center justify-between gap-4 brand-band rounded-xl px-5 py-4">
            <div>
                <div class="flex items-center gap-2 text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">
                    <span>Results</span>
                    <span class="h-3 w-px bg-white/15"></span>
                    <span class="{{ ($dataMode ?? 'demo') === 'demo' ? 'text-[#e4c98f]' : 'text-[#c7e2d0]' }}">{{ ($dataMode ?? 'demo') === 'demo' ? 'Sample data' : 'Live data' }}</span>
                </div>
                <h1 class="mt-1 font-display text-[26px] font-bold tracking-[-0.03em] text-[#f7f5ee]">Prediction history</h1>
            </div>
            <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-white/20 px-3 py-1.5 text-[10px] font-semibold text-[#d7e8dc] hover:bg-white/10">
                <i data-lucide="arrow-left" class="h-3 w-3"></i> Prediction desk
            </a>
        </div>

        <x-sport-tabs :active="$activeSport ?? null" route="results.index" class="mt-3" />

        <form method="GET" action="{{ route('results.index') }}" data-ajax="true" class="surface mt-3 flex flex-wrap items-end gap-2 p-3">
            <input type="hidden" name="sport" value="{{ $activeSport ?? \App\Support\SportCatalog::default() }}">
            <div class="min-w-[180px] flex-1">
                <label class="label" for="q">Match</label>
                <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search fixture" class="input h-9 text-xs">
            </div>
            <div>
                <label class="label" for="league">League</label>
                <select id="league" name="league" class="select h-9 min-w-[130px] text-xs">
                    <option value="">All leagues</option>
                    @foreach ($leagues as $league)
                        <option value="{{ $league->id }}" @selected((string) ($filters['league'] ?? '') === (string) $league->id)>{{ $league->filterLabel() }} ({{ $league->matches_count }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="market">Market</label>
                <select id="market" name="market" class="select h-9 min-w-[150px] text-xs">
                    <option value="">All markets</option>
                    @php
                        $categoryLabels = ['result' => 'Match result', 'goals' => 'Goals', 'halftime' => 'Half-time', 'score' => 'Score', 'corners' => 'Corners', 'cards' => 'Cards'];
                    @endphp
                    @foreach (($markets ?? collect())->groupBy('category') as $category => $group)
                        <optgroup label="{{ $categoryLabels[$category] ?? ucfirst((string) $category) }}">
                            <option value="{{ $category }}" @selected(($filters['market'] ?? '') === $category)>All {{ strtolower($categoryLabels[$category] ?? $category) }} markets</option>
                            @foreach ($group as $market)
                                <option value="{{ $market->name }}" @selected(($filters['market'] ?? '') === $market->name)>{{ $market->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="status">Status</label>
                <select id="status" name="status" class="select h-9 min-w-[110px] text-xs">
                    <option value="">Settled</option>
                    @foreach (['won' => 'Won', 'lost' => 'Lost', 'void' => 'Void', 'pending' => 'Pending'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="source">Record</label>
                <select id="source" name="source" class="select h-9 min-w-[130px] text-xs">
                    <option value="live" @selected(($filters['source'] ?? 'live') === 'live')>Live record</option>
                    <option value="backtest" @selected(($filters['source'] ?? '') === 'backtest')>Backtest</option>
                    <option value="all" @selected(($filters['source'] ?? '') === 'all')>All records</option>
                </select>
            </div>
            <div>
                <label class="label" for="from">From</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="input h-9 text-xs">
            </div>
            <div>
                <label class="label" for="to">To</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="input h-9 text-xs">
            </div>
            <button class="btn-primary h-9 px-3" aria-label="Apply filters"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
            @if (collect($filters)->except('source')->filter()->isNotEmpty())
                <a href="{{ route('results.index') }}" class="grid h-9 w-9 place-items-center rounded-lg border border-[#dedacf] text-slate-500 hover:text-slate-200" aria-label="Clear filters"><i data-lucide="x" class="h-3.5 w-3.5"></i></a>
            @endif
        </form>

        @if ($backtestFallback ?? false)
            <p class="mt-2 rounded-lg border border-[#e4d9bd] bg-[#fbf6e8] px-3 py-2 text-[10px] leading-relaxed text-[#8a6b2a]">
                No live picks have settled yet. Showing the retrospective model record for finished matches instead. Live results will take over automatically once the first published picks finish.
            </p>
        @endif

        @if (($backtestCount ?? 0) > 0 && ($filters['source'] ?? 'live') !== 'live')
            <p class="mt-2 text-[9px] leading-relaxed text-slate-500">
                {{ number_format($backtestCount) }} settled rows are marked
                <span class="rounded-full border border-[#e4d9bd] bg-[#fbf6e8] px-1.5 py-0.5 text-[7px] font-bold uppercase tracking-[0.06em] text-[#8a6b2a]">backtest</span>
                — the current model scored those matches after they finished, so they show what the model would have picked, not what Betly published before kick-off. Those matches are also part of the model's training data, so the hit rate is optimistic (in-sample). The live record is shown by default; choose Backtest to inspect them.
            </p>
        @endif

        @if ($history->isNotEmpty())
            <div class="surface mt-3 overflow-hidden">
                <div class="hidden grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_140px_80px_120px_80px] gap-3 border-b border-[#e8ece7] bg-[#fafcf9] px-4 py-2.5 text-[8px] font-bold uppercase tracking-[0.1em] text-slate-500 md:grid">
                    <span>Match</span>
                    <span>Market / pick</span>
                    <span>Kick-off</span>
                    <span class="text-right">Probability</span>
                    <span>Actual</span>
                    <span class="text-right">Status</span>
                </div>

                <div class="divide-y divide-[#edf0eb]">
                    @foreach ($history as $row)
                        @php
                            $score = $row->snapshot['score'] ?? null;
                            $matchUrl = $row->fixture_id ? route('results.show', $row->fixture_id) : null;
                        @endphp
                        <div class="grid gap-2 px-4 py-3 transition hover:bg-[#fbfcfa] md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_140px_80px_120px_80px] md:items-center md:gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($matchUrl)
                                        <a href="{{ $matchUrl }}" class="truncate text-[12px] font-semibold text-slate-200 hover:text-[#1d7047] hover:underline">{{ $row->fixture_label }}</a>
                                    @else
                                        <p class="truncate text-[12px] font-semibold text-slate-200">{{ $row->fixture_label }}</p>
                                    @endif
                                    @if ($score && isset($score['home'], $score['away']))
                                        <span class="shrink-0 rounded bg-[#f5f7f4] px-1.5 py-0.5 font-mono text-[9px] font-bold tabular text-slate-300">{{ $score['home'] }}–{{ $score['away'] }}</span>
                                    @endif
                                </div>
                                <p class="text-[9px] text-slate-500">
                                    {{ $row->league_name }}
                                    @if ($row->is_backtest)
                                        <span class="ml-1 rounded-full border border-[#e4d9bd] bg-[#fbf6e8] px-1.5 py-0.5 text-[7px] font-bold uppercase tracking-[0.06em] text-[#8a6b2a]" title="Scored retrospectively by the current model after the match finished. These matches were part of the model's training data, so the hit rate is optimistic.">backtest</span>
                                    @endif
                                    @if ($matchUrl)
                                        <a href="{{ $matchUrl }}" class="ml-1.5 inline-flex items-center gap-0.5 font-semibold text-[#1d7047] hover:underline">View match <i data-lucide="arrow-up-right" class="h-2.5 w-2.5"></i></a>
                                    @endif
                                </p>
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-[11px] text-slate-300">{{ $row->outcome_label }}</p>
                                <p class="truncate text-[9px] text-slate-500">{{ $row->market_name }}</p>
                            </div>
                            <p class="text-[10px] text-slate-500">{{ $row->kickoff_at->format('d M Y, H:i') }}</p>
                            <p class="text-[11px] font-bold tabular text-slate-200 md:text-right">{{ number_format((float) $row->probability, 1) }}%</p>
                            <p class="truncate text-[10px] text-slate-500">{{ $row->snapshot['actual_outcome'] ?? '—' }}</p>
                            <div class="md:text-right">
                                <span class="inline-flex items-center gap-1.5 text-[9px] font-bold uppercase tracking-[0.06em] {{ $row->status->value === 'won' ? 'text-[#1d7047]' : ($row->status->value === 'lost' ? 'text-rose-300' : 'text-slate-500') }}">
                                    <span class="h-1 w-1 rounded-full bg-current"></span>{{ $row->status->label() }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-3">{{ $history->links() }}</div>
        @else
            <x-empty-state class="mt-3" icon="clock" title="No settled results match those filters" description="Pending live picks are available under the Pending status filter. Backtest results are available under the Backtest record filter." action-label="Clear filters" :action-url="route('results.index')" />
        @endif
    </div>
@endsection
