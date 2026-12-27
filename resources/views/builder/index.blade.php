@extends('layouts.app')

@section('title', 'Prediction builder — Betly')
@section('description', 'Select model predictions across markets and prepare a SportyBet, Bet9ja or BetKing-compatible slip. Real booking codes only.')

@include('partials.meta', ['robots' => 'noindex, follow'])

@php
    $selectedProbability = $selections->reduce(fn ($carry, $prediction) => $carry * ((float) $prediction->probability / 100), 1.0) * 100;
    $totalOdds = $selections->isNotEmpty()
        ? $selections->reduce(function (float $carry, $prediction): float {
            $bookmakerOdds = $prediction->odds !== null && (float) $prediction->odds > 1.0
                ? (float) $prediction->odds
                : null;

            $odds = $bookmakerOdds
                ?? ((float) $prediction->probability > 0 ? 100 / (float) $prediction->probability : 1.0);

            return $carry * $odds;
        }, 1.0)
        : null;
    $totalOddsUsesModel = $selections->contains(
        fn ($prediction) => $prediction->odds === null || (float) $prediction->odds <= 1.0,
    );
@endphp

@php $freeMarkets = config('plans.free_markets', []); @endphp

@section('content')
    <section class="relative border-b border-white/[0.07]">
        <div class="pointer-events-none absolute inset-0 grid-glow opacity-25"></div>
        <div class="shell relative py-10 sm:py-12">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                <div class="max-w-2xl">
                    <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Prediction builder</p>
                    <h1 class="mt-3 font-display text-[30px] font-bold tracking-tight text-white sm:text-4xl">Compose your slip. Keep the reasoning.</h1>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">Choose one market per match, compare probability and confidence, then prepare a bookmaker-compatible selection list for SportyBet, Bet9ja or BetKing.</p>
                </div>
                <div class="flex items-center gap-2 text-[10px] text-slate-500">
                    @foreach ([['1', 'Select picks'], ['2', 'Choose bookmaker'], ['3', 'Create slip']] as $step)
                        <span class="flex items-center gap-1.5 rounded-full border border-white/10 bg-white/[0.03] px-3 py-1.5"><span class="grid h-4 w-4 place-items-center rounded-full bg-electric-400/15 font-mono text-[9px] font-bold text-electric-300">{{ $step[0] }}</span>{{ $step[1] }}</span>
                        @if (! $loop->last)<i data-lucide="chevron-right" class="h-3 w-3"></i>@endif
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="shell grid gap-6 py-8 lg:grid-cols-[1.45fr_0.85fr] lg:items-start">
        <div class="space-y-5">
            <div class="surface p-4 sm:p-5" id="auto-pick">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-electric-400/10 text-electric-300 ring-1 ring-inset ring-electric-400/20">
                            <i data-lucide="sparkles" class="h-4 w-4"></i>
                        </span>
                        <div>
                            <h2 class="font-display text-[18px] font-bold text-white">Auto-pick my slip</h2>
                            <p class="mt-1 text-[11px] leading-relaxed text-slate-500">Choose a target total odds and a match day. The model selects the strongest recommended calls up to your plan limit; review and remove any pick before creating a slip.</p>
                        </div>
                    </div>
                    <span class="badge border-white/10 bg-white/[0.04] text-slate-400">Up to {{ $selectionLimit >= PHP_INT_MAX ? 'unlimited' : $selectionLimit }} picks</span>
                </div>

                <form method="POST" action="{{ route('builder.auto-pick') }}" class="mt-4 grid gap-3 sm:grid-cols-2 sm:items-end">
                    @csrf
                    <div>
                        <label class="label" for="auto-pick-target">Target total odds</label>
                        <select id="auto-pick-target" name="target_odds" class="select">
                            @foreach ($autoPick['presets'] as $preset)
                                @php $presetLocked = (float) $preset > $autoPick['max_target'] + 0.0001; @endphp
                                <option value="{{ $preset }}" @disabled($presetLocked) @selected((string) old('target_odds', $autoPick['presets'][0]) === (string) $preset)>
                                    {{ number_format((float) $preset, 2) }} odds{{ $presetLocked ? ' — Pro' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="auto-pick-date">Match date</label>
                        <select id="auto-pick-date" name="date" class="select">
                            @foreach (['today' => 'Today', 'tomorrow' => 'Tomorrow', 'weekend' => 'Weekend'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('date', $autoPick['date']) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn-primary h-[42px] px-4"><i data-lucide="sparkles" class="h-4 w-4"></i> Auto-pick</button>
                    </div>
                </form>

                @if ($errors->has('target_odds') || $errors->has('date'))
                    <p class="mt-2 text-[10px] text-rose-300">{{ $errors->first('target_odds') ?: $errors->first('date') }}</p>
                @endif

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-[9px] leading-relaxed text-slate-600">Uses bookmaker odds when available and model fair odds otherwise. Auto-pick replaces your current selections.</p>
                    @if (! $accountHasPremium)
                        <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 text-[9px] font-semibold uppercase tracking-[0.08em] text-electric-300 hover:text-slate-100">Unlock 5, 10 and 20 odds <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                    @endif
                </div>
            </div>

            <div class="surface p-4 sm:p-5">
                <form method="GET" action="{{ route('builder.index') }}" data-ajax="true" class="grid gap-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
                    <div>
                        <label class="label" for="league">League</label>
                        <select id="league" name="league" class="select">
                            <option value="">All leagues</option>
                            @foreach ($leagues as $league)
                                <option value="{{ $league->id }}" @selected((string) ($filters['league'] ?? '') === (string) $league->id)>{{ $league->filterLabel() }} ({{ $league->matches_count }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="market">Market</label>
                        <select id="market" name="market" class="select">
                            <option value="">All markets</option>
                            @foreach ($markets as $market)
                                <option value="{{ $market->code }}" @selected(($filters['market'] ?? '') === $market->code)>{{ $market->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="confidence">Confidence</label>
                        <select id="confidence" name="confidence" class="select">
                            <option value="">Any</option>
                            @foreach (['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['confidence'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn-primary h-[42px] px-4"><i data-lucide="filter" class="h-4 w-4"></i></button>
                </form>
            </div>

            <div class="flex items-center justify-between">
                <h2 class="font-display text-[18px] font-bold text-white">Recommended picks</h2>
                <span class="text-[11px] text-slate-500">{{ $available->count() }} available</span>
            </div>

            <div class="space-y-2.5">
                @forelse ($available as $prediction)
                    @php
                        $fixture = $prediction->fixture;
                        $alreadySelected = in_array($fixture->id, $selectedFixtureIds, true);
                    @endphp
                    <div class="surface p-4">
                        <div class="mb-2.5 flex items-center justify-between gap-2">
                            <x-sport-badge :sport="$fixture->sport" />
                            <span class="font-mono text-[9px] uppercase tracking-[0.08em] text-slate-500">{{ $fixture->league->short_name }}</span>
                        </div>
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div class="flex min-w-0 flex-1 items-center gap-3">
                                <div class="flex -space-x-2">
                                    <x-team-crest :team="$fixture->homeTeam" size="sm" />
                                    <x-team-crest :team="$fixture->awayTeam" size="sm" />
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-white">{{ $fixture->homeTeam->short_name ?: $fixture->homeTeam->name }} <span class="text-slate-500">vs</span> {{ $fixture->awayTeam->short_name ?: $fixture->awayTeam->name }}</p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500">
                                        <span>{{ $fixture->kickoff_at->format('D j M, H:i') }}</span>
                                        <span>·</span>
                                        <span class="text-slate-400">{{ $prediction->market->name }}</span>
                                        <x-market-help :market="$prediction->market" />
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-3 sm:justify-end">
                                <div class="min-w-0 sm:text-right">
                                    <p class="truncate text-xs font-semibold text-white">{{ $prediction->outcome_label }}</p>
                                    <div class="mt-1 flex items-center gap-2 sm:justify-end">
                                        <span class="font-mono text-sm font-bold text-electric-300">{{ number_format((float) $prediction->probability, 1) }}%</span>
                                        <x-confidence-badge :confidence="$prediction->confidence" class="!px-2 !py-0.5 !text-[8px]" />
                                    </div>
                                </div>
                                @if ($alreadySelected)
                                    <span class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-electric-400/20 bg-electric-400/10 px-3 text-[10px] font-semibold text-electric-300"><i data-lucide="check" class="h-3.5 w-3.5"></i> Selected</span>
                                @elseif (! $accountHasPremium && ! in_array($prediction->market->code, $freeMarkets, true))
                                    <a href="{{ route('pricing') }}" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#d9ded7] bg-[#f7f7f2] px-3 text-[10px] font-semibold text-[#1d7047]"><i data-lucide="lock" class="h-3.5 w-3.5"></i> Pro</a>
                                @else
                                    <form method="POST" action="{{ route('builder.add', $prediction) }}" data-ajax="true">
                                        @csrf
                                        <button type="submit" class="btn-primary btn-sm h-9"><i data-lucide="plus" class="h-3.5 w-3.5"></i> Add</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <x-empty-state icon="search" title="No recommended picks match" description="Widen the filters, or open a match analysis page to choose another market outcome." action-label="Browse all predictions" :action-url="route('predictions.index')" />
                @endforelse
            </div>
        </div>

        {{-- Selection panel --}}
        <aside class="space-y-4 lg:sticky lg:top-24">
            <div class="surface p-5">
                <div class="flex items-center justify-between">
                    <h2 class="font-display text-[18px] font-bold text-white">Your selections</h2>
                    <span class="badge {{ $selections->count() > 0 ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-white/10 bg-white/[0.04] text-slate-400 ring-white/10' }}">{{ $selections->count() }}/{{ $selectionLimit >= PHP_INT_MAX ? '∞' : $selectionLimit }}</span>
                </div>

                @if (! $accountHasPremium)
                    <a href="{{ route('pricing') }}" class="mt-3 flex items-center justify-between rounded-lg bg-[#edf4ee] px-3 py-2 text-[9px] font-semibold text-[#1d7047] hover:bg-[#e4efe6]"><span>Unlock all markets and 20 picks</span><span class="text-[8px] uppercase tracking-[0.05em]">From ₦5,000/week →</span></a>
                @endif

                @if ($selections->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach ($selections as $prediction)
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-[11px] font-semibold text-white">{{ $prediction->fixture->homeTeam->short_name ?: $prediction->fixture->homeTeam->name }} vs {{ $prediction->fixture->awayTeam->short_name ?: $prediction->fixture->awayTeam->name }}</p>
                                        <p class="mt-0.5 flex items-center gap-1.5 text-[10px] text-slate-500">
                                            <span class="truncate">{{ $prediction->market->name }}</span>
                                            <x-market-help :market="$prediction->market" />
                                        </p>
                                        <p class="mt-1 truncate text-xs text-slate-300">{{ $prediction->outcome_label }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('builder.remove', $prediction) }}" data-ajax="true">
                                        @csrf
                                        <button type="submit" class="text-slate-600 transition hover:text-rose-300" title="Remove selection" aria-label="Remove {{ $prediction->outcome_label }}"><i data-lucide="x" class="h-3.5 w-3.5"></i></button>
                                    </form>
                                </div>
                                <div class="mt-2 flex items-center justify-between">
                                    <span class="font-mono text-[10px] text-electric-300">{{ number_format((float) $prediction->probability, 1) }}%</span>
                                    <span class="text-[9px] text-slate-600">{{ $prediction->fixture->kickoff_at->format('D H:i') }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-4 space-y-2 rounded-xl border border-white/[0.07] bg-ink-900/60 p-3 text-[11px]">
                        <div class="flex justify-between"><span class="text-slate-500">Selections</span><span class="font-semibold text-white">{{ $selections->count() }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Combined model probability*</span><span class="font-mono font-semibold text-electric-300">{{ number_format($selectedProbability, 2) }}%</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Total odds{{ $totalOddsUsesModel ? ' (est.)' : '' }}</span><span class="font-mono font-semibold text-white">{{ $totalOdds ? number_format($totalOdds, 2) : '—' }}</span></div>
                    </div>
                    <p class="mt-2 text-[9px] leading-relaxed text-slate-600">*Product of model probabilities. Selections may be correlated, so this is not a mathematically precise accumulator probability. Total odds use bookmaker prices where available, otherwise model fair odds.</p>

                    <form method="POST" action="{{ route('builder.clear') }}" data-ajax="true" class="mt-3">
                        @csrf
                        <button type="submit" class="btn-ghost btn-sm w-full text-slate-500 hover:text-rose-300"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i> Clear builder</button>
                    </form>
                @else
                    <div class="mt-6 rounded-xl border border-dashed border-white/10 bg-white/[0.02] p-6 text-center">
                        <span class="mx-auto grid h-10 w-10 place-items-center rounded-xl bg-white/[0.04] text-slate-500"><i data-lucide="layers" class="h-5 w-5"></i></span>
                        <p class="mt-3 text-xs font-semibold text-slate-300">No selections yet</p>
                        <p class="mt-1 text-[10px] leading-relaxed text-slate-500">Add recommended picks from this page or from any match analysis.</p>
                    </div>
                @endif
            </div>

            @if ($selections->isNotEmpty())
                <form method="POST" action="{{ route('builder.store') }}" class="surface p-5">
                    @csrf
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400">Create a bookmaker slip</p>
                    <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">Choose a bookmaker that can create an automatic code for every selection. The code is generated and verified automatically when you create the slip.</p>

                    @if ($errors->has('selections'))
                        <div class="mt-3 flex items-start gap-2 rounded-lg border border-rose-400/20 bg-rose-500/[0.06] p-3">
                            <i data-lucide="circle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-rose-300"></i>
                            <p class="text-[10px] leading-relaxed text-rose-100/85">{{ $errors->first('selections') }}</p>
                        </div>
                    @endif

                    @php
                        $directBookmakers = $bookmakers->filter(fn ($bookmaker) => $bookmakerSupport[$bookmaker->slug]['supported'] ?? false)->values();
                        $blockedBookmakers = $bookmakers->reject(fn ($bookmaker) => $bookmakerSupport[$bookmaker->slug]['supported'] ?? false)->values();
                    @endphp

                    @if ($directBookmakers->isNotEmpty())
                        <div class="mt-3 grid gap-2">
                            @foreach ($directBookmakers as $bookmaker)
                                <button type="submit" name="bookmaker" value="{{ $bookmaker->slug }}" class="group flex items-center gap-3 rounded-xl border p-3 text-left transition hover:border-electric-400/30 hover:bg-electric-400/[0.04] {{ ($preferredBookmaker ?? '') === $bookmaker->slug ? 'border-electric-400/40 bg-electric-400/[0.08]' : 'border-white/10 bg-white/[0.02]' }}">
                                    @if ($bookmaker->logo_url)
                                        <img src="{{ $bookmaker->logo_url }}" alt="{{ $bookmaker->name }}" class="h-6 w-auto">
                                    @else
                                        <span class="text-xs font-semibold text-white">{{ $bookmaker->name }}</span>
                                    @endif
                                    <div class="ml-auto min-w-0 text-right">
                                        <p class="text-[10px] font-semibold text-white">Create {{ $bookmaker->name }} slip</p>
                                        <p class="text-[9px] text-slate-500">{{ $bookmakerSupport[$bookmaker->slug]['missing'] === [] ? 'Code generated automatically' : 'Code generated automatically for supported picks' }}</p>
                                    </div>
                                    <i data-lucide="arrow-right" class="h-3.5 w-3.5 shrink-0 text-slate-500 transition group-hover:translate-x-0.5 group-hover:text-electric-300"></i>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <div class="mt-3 flex items-start gap-2 rounded-lg border border-amber-400/15 bg-amber-400/[0.05] p-3">
                            <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-300"></i>
                            <p class="text-[9px] leading-relaxed text-amber-100/75">No single bookmaker can automatically create a code for every pick in this slip. Remove a pick that is not supported by your preferred bookmaker. Each bookmaker below shows exactly what needs removing.</p>
                        </div>
                    @endif

                    @if ($blockedBookmakers->isNotEmpty())
                        <div class="mt-3 space-y-2">
                            <p class="text-[9px] font-semibold uppercase tracking-[0.12em] text-slate-500">Bookmaker status for this slip</p>
                            @foreach ($blockedBookmakers as $bookmaker)
                                @php $missing = $bookmakerSupport[$bookmaker->slug]['missing'] ?? []; @endphp
                                <div class="rounded-xl border border-white/10 bg-white/[0.02] p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-semibold text-slate-200">{{ $bookmaker->name }}</span>
                                        <span class="rounded-full border border-white/10 bg-white/[0.03] px-2 py-0.5 text-[8px] font-semibold uppercase tracking-[0.06em] text-slate-400">{{ count($missing) }} unsupported</span>
                                    </div>
                                    <p class="mt-1.5 text-[9px] leading-relaxed text-slate-500">Remove these picks to create a {{ $bookmaker->name }} slip:</p>
                                    <ul class="mt-1.5 space-y-1">
                                        @foreach (array_slice($missing, 0, 4) as $item)
                                            <li class="flex items-start gap-1.5 text-[9px] leading-relaxed text-amber-100/75"><span class="mt-1 h-1 w-1 shrink-0 rounded-full bg-amber-300/70"></span><span>{{ $item }}</span></li>
                                        @endforeach
                                        @if (count($missing) > 4)
                                            <li class="text-[9px] text-slate-500">+{{ count($missing) - 4 }} more</li>
                                        @endif
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-3 flex items-start gap-2 rounded-lg border border-[#d7e5da]/50 bg-[#f1f7f2]/50 p-2.5">
                        <i data-lucide="shield-check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#1d7047]"></i>
                        <p class="text-[9px] leading-relaxed text-slate-500">Betly never invents a booking code. It is shown only after the bookmaker's own system confirms it.</p>
                    </div>
                </form>
            @endif

            <div class="rounded-2xl border border-rose-400/15 bg-rose-500/[0.04] p-4">
                <div class="flex items-center gap-2">
                    <span class="grid h-5 min-w-5 place-items-center rounded border border-rose-400/30 bg-rose-500/10 text-[8px] font-bold text-rose-300">18+</span>
                    <p class="text-[11px] font-semibold text-rose-200">Play responsibly</p>
                </div>
                <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">Probabilities are estimates, not guarantees. Only stake what you can afford to lose.</p>
            </div>
        </aside>
    </section>
@endsection
