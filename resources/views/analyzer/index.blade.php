@extends('layouts.app')

@section('title', 'Bet-Code Analyzer for SportyBet, Bet9ja & BetKing | Betly')
@section('description', 'Enter a SportyBet, Bet9ja or BetKing booking code and Betly resolves every game, then scores each leg with model probabilities and bookmaker-implied odds.')

@include('partials.meta')

@section('content')
    @php
        $freeMarkets = config('plans.free_markets', []);
        $analyzerAccess = $analyzerAccess ?? [
            'allowed' => false,
            'can_start' => false,
            'reason' => 'sign_in',
            'trial' => false,
            'days_left' => null,
        ];
        $analyzerBlocked = ! ($analyzerAccess['allowed'] ?? false) && ! ($analyzerAccess['can_start'] ?? false);
        $formatProbability = fn ($value) => $value === null
            ? '—'
            : (($value > 0 && $value < 0.1) ? '<0.1%' : number_format((float) $value, 1).'%');
    @endphp

    <div class="shell py-6">
        <div class="rounded-xl bg-[#103d2a] px-5 py-6">
            <p class="text-[9px] font-bold uppercase tracking-[0.14em] text-[#9ebbaa]">Bet-code analyzer</p>
            <h1 class="mt-2 font-display text-[30px] font-bold tracking-[-0.03em] text-[#f7f5ee]">Check a code. See every leg.</h1>
            <p class="mt-2 max-w-2xl text-[12px] leading-relaxed text-[#aec7b8]">
                Paste a booking code and Betly pulls the games automatically, then scores each leg with the model probability and the bookmaker-implied probability.
            </p>
        </div>

        @if ($analyzerMessage)
            <div class="mt-4 rounded-lg border border-[#e8dcc1] bg-[#faf6ec] px-4 py-3">
                <p class="text-[9px] font-bold uppercase tracking-[0.06em] text-[#8a6b2a]">Analyzer access</p>
                <p class="mt-1 text-[10px] leading-relaxed text-[#8a6b2a]">{{ $analyzerMessage }}</p>
            </div>
        @endif

        @if (($analyzerAccess['reason'] ?? null) === 'trial_active')
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#cfe0d4] bg-[#edf4ee] px-4 py-2.5">
                <p class="text-[10px] font-semibold text-[#1d7047]">Free Analyzer trial · {{ (int) $analyzerAccess['days_left'] }} day(s) left</p>
                <a href="{{ route('pricing') }}" class="text-[10px] font-bold text-[#1d7047] underline">Upgrade to Pro</a>
            </div>
        @elseif (($analyzerAccess['reason'] ?? null) === 'trial_available')
            <div class="mt-4 rounded-lg border border-[#cfe0d4] bg-[#edf4ee] px-4 py-2.5">
                <p class="text-[10px] font-semibold text-[#1d7047]">Your 3-day free Analyzer trial starts when you analyse your first code.</p>
            </div>
        @elseif (($analyzerAccess['reason'] ?? null) === 'verify_email')
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#e8dcc1] bg-[#faf6ec] px-4 py-2.5">
                <p class="text-[10px] font-semibold text-[#8a6b2a]">Verify your email address to start the 3-day Analyzer trial.</p>
                <a href="{{ route('verification.notice') }}" class="text-[10px] font-bold text-[#8a6b2a] underline">Verify email</a>
            </div>
        @elseif (($analyzerAccess['reason'] ?? null) === 'trial_expired')
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#e2caca] bg-[#fbf4f4] px-4 py-2.5">
                <p class="text-[10px] font-semibold text-[#a13b3b]">Your 3-day Analyzer trial has ended.</p>
                <a href="{{ route('pricing') }}" class="text-[10px] font-bold text-[#a13b3b] underline">Upgrade to Pro</a>
            </div>
        @elseif (($analyzerAccess['reason'] ?? null) === 'sign_in')
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#e8dcc1] bg-[#faf6ec] px-4 py-2.5">
                <p class="text-[10px] font-semibold text-[#8a6b2a]">Sign in to start your 3-day free Analyzer trial.</p>
                <a href="{{ route('login') }}" class="text-[10px] font-bold text-[#8a6b2a] underline">Sign in</a>
            </div>
        @endif

        <form method="POST" action="{{ route('analyzer.analyze') }}" data-ajax="true" class="surface mt-4 p-4">
            @csrf

            @if ($lookupMessage)
                <div class="mb-3 rounded-lg border border-[#e8dcc1] bg-[#faf6ec] px-3 py-2.5">
                    <p class="text-[9px] font-bold uppercase tracking-[0.06em] text-[#8a6b2a]">Could not fetch this code</p>
                    <p class="mt-1 text-[10px] leading-relaxed text-[#8a6b2a]">{{ $lookupMessage }}</p>
                </div>
            @endif

            <div class="grid gap-3 lg:grid-cols-3 lg:items-end">
                <div>
                    <label class="label" for="code">Booking code</label>
                    <input id="code" name="code" type="text" maxlength="120" value="{{ old('code', $code) }}"
                           class="input font-mono uppercase tracking-[0.08em]" placeholder="e.g. 2L6XK9 or BETLY-12"
                           autocomplete="off" autofocus>
                    @error('code')<p class="mt-1 text-[10px] text-rose-400">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="bookmaker">Bookmaker</label>
                    <select id="bookmaker" name="bookmaker" class="select">
                        <option value="">Auto-detect / Betly slip</option>
                        @foreach ($bookmakers as $bookmaker)
                            <option value="{{ $bookmaker->slug }}" @selected(old('bookmaker', request('bookmaker')) === $bookmaker->slug)>{{ $bookmaker->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary h-10" @disabled($analyzerBlocked)>
                    <i data-lucide="wand-2" class="h-4 w-4"></i> {{ $analyzerBlocked ? 'Upgrade to analyse' : 'Analyze code' }}
                </button>
            </div>

            <details class="mt-3 rounded-xl border border-[#e8ece7] bg-[#fbfcfa] p-3" @if ($lookupMessage) open @endif>
                <summary class="cursor-pointer text-[10px] font-semibold uppercase tracking-[0.06em] text-slate-500">Paste the slip text</summary>
                <p class="mt-1 text-[9px] leading-relaxed text-slate-500">One leg per line: <span class="font-mono">Home vs Away | Market | Outcome</span></p>
                <textarea id="slip_text" name="slip_text" rows="5" class="textarea mt-2 font-mono text-[10px]" placeholder="Arsenal vs Chelsea | Match Result | Home Win&#10;PSG vs Marseille | Both Teams To Score | Both Teams To Score — Yes">{{ old('slip_text') }}</textarea>
                @error('slip_text')<p class="mt-1 text-[10px] text-rose-400">{{ $message }}</p>@enderror
            </details>

            <p class="mt-2 text-[9px] leading-relaxed text-slate-500">
                SportyBet and BetKing read automatically. Bet9ja and others need a configured lookup endpoint; if a book blocks the request, paste the slip text.
            </p>
        </form>

        @if ($result)
            {{-- Verdict summary --}}
            <div class="surface mt-4 overflow-hidden">
                <div class="grid gap-5 p-5 lg:grid-cols-2 lg:items-center">
                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-slate-500">Model verdict</p>
                            <span class="rounded-full border px-2.5 py-1 text-[9px] font-bold uppercase tracking-[0.06em]
                                {{ $result['grade']['tone'] === 'emerald' ? 'border-[#cfe0d4] bg-[#edf4ee] text-[#1d7047]' : '' }}
                                {{ $result['grade']['tone'] === 'amber' ? 'border-[#e8dcc1] bg-[#faf6ec] text-[#8a6b2a]' : '' }}
                                {{ $result['grade']['tone'] === 'orange' ? 'border-[#ecd7c0] bg-[#fbf1e8] text-[#a3561f]' : '' }}
                                {{ $result['grade']['tone'] === 'rose' ? 'border-[#e2caca] bg-[#fbf4f4] text-[#a13b3b]' : '' }}">
                                {{ $result['grade']['label'] }}
                            </span>
                        </div>

                        <p class="mt-3 font-display text-5xl font-bold leading-none tracking-[-0.03em] text-[#103d2a]">
                            {{ $formatProbability($result['combined_probability']) }}
                        </p>
                        <p class="mt-1 text-[10px] text-slate-500">
                            @if ($result['combined_source'] === 'model')
                                model estimate of the full slip landing
                            @elseif ($result['combined_source'] === 'market')
                                bookmaker-implied chance of the full slip landing
                            @else
                                partial estimate — some legs have no price
                            @endif
                        </p>
                        <p class="mt-2 text-[10px] leading-relaxed text-slate-500">{{ $result['grade']['note'] }}</p>

                        @if ($code)
                            <p class="mt-3 rounded-lg bg-[#f4f7f2] px-2.5 py-1.5 text-[9px] text-slate-500">
                                Code <span class="font-mono font-semibold text-slate-200">{{ $code }}</span>
                                @if ($source) <span class="text-slate-400">· {{ $source }}</span>@endif
                            </p>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <div class="rounded-lg border border-[#eef1ec] bg-[#fbfcfa] p-3">
                            <p class="text-[8px] uppercase tracking-[0.06em] text-slate-500">Legs</p>
                            <p class="mt-1 text-lg font-bold text-slate-200">{{ $result['count'] }}</p>
                        </div>
                        <div class="rounded-lg border border-[#eef1ec] bg-[#fbfcfa] p-3">
                            <p class="text-[8px] uppercase tracking-[0.06em] text-slate-500">Model legs</p>
                            <p class="mt-1 text-lg font-bold text-slate-200">{{ $result['model_count'] }}/{{ $result['count'] }}</p>
                        </div>
                        <div class="rounded-lg border border-[#eef1ec] bg-[#fbfcfa] p-3">
                            <p class="text-[8px] uppercase tracking-[0.06em] text-slate-500">Fair odds</p>
                            <p class="mt-1 text-lg font-bold text-slate-200">{{ $result['fair_odds'] ? number_format($result['fair_odds'], 2) : '—' }}</p>
                        </div>
                        <div class="rounded-lg border border-[#eef1ec] bg-[#fbfcfa] p-3">
                            <p class="text-[8px] uppercase tracking-[0.06em] text-slate-500">Model combo</p>
                            @if ($result['combined_model'] !== null)
                                <p class="mt-1 text-lg font-bold text-[#1d7047]">{{ $formatProbability($result['combined_model']) }}</p>
                                <p class="mt-0.5 text-[7px] uppercase tracking-[0.04em] text-slate-500">all legs scored</p>
                            @elseif ($result['combined_partial'] !== null)
                                <p class="mt-1 text-lg font-bold text-[#1d7047]">{{ $formatProbability($result['combined_partial']) }}</p>
                                <p class="mt-0.5 text-[7px] uppercase tracking-[0.04em] text-slate-500">{{ $result['model_count'] }} of {{ $result['count'] }} legs</p>
                            @else
                                <p class="mt-1 text-lg font-bold text-slate-200">—</p>
                                <p class="mt-0.5 text-[7px] uppercase tracking-[0.04em] text-slate-500">no legs scored</p>
                            @endif
                        </div>
                        <div class="rounded-lg border border-[#eef1ec] bg-[#fbfcfa] p-3">
                            <p class="text-[8px] uppercase tracking-[0.06em] text-slate-500">Market implied</p>
                            <p class="mt-1 text-lg font-bold text-slate-200">{{ $formatProbability($result['combined_market']) }}</p>
                            <p class="mt-0.5 text-[7px] uppercase tracking-[0.04em] text-slate-500">from the odds</p>
                        </div>
                        <div class="rounded-lg border border-[#eef1ec] bg-[#fbfcfa] p-3">
                            <p class="text-[8px] uppercase tracking-[0.06em] text-slate-500">Average leg</p>
                            <p class="mt-1 text-lg font-bold text-slate-200">{{ number_format($result['average_leg'], 1) }}%</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Legs table --}}
            <div class="surface mt-4 overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#eef1ec] px-4 py-3">
                    <div>
                        <h2 class="font-display text-[16px] font-bold text-white">Every leg</h2>
                        <p class="mt-0.5 text-[9px] text-slate-500">Model = Betly model · Implied = bookmaker odds · Edge = model − implied. On small screens, scroll sideways for every column.</p>
                    </div>
                    <span class="rounded-full bg-[#edf4ee] px-2.5 py-1 text-[9px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">{{ $result['count'] }} legs</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left" style="min-width: 780px;">
                        <thead class="bg-[#fbfcfa] text-[8px] uppercase tracking-[0.08em] text-slate-500">
                            <tr>
                                <th class="px-4 py-2 font-semibold">#</th>
                                <th class="px-3 py-2 font-semibold">Match</th>
                                <th class="px-3 py-2 font-semibold">Selection</th>
                                <th class="px-3 py-2 text-right font-semibold">Odds</th>
                                <th class="px-3 py-2 text-right font-semibold">Model</th>
                                <th class="px-3 py-2 text-right font-semibold">Implied</th>
                                <th class="px-3 py-2 text-right font-semibold">Edge</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f1f4ef]">
                            @foreach ($result['legs'] as $index => $leg)
                                @php
                                    $edge = $leg['model_probability'] !== null && $leg['implied_probability'] !== null
                                        ? (float) $leg['model_probability'] - (float) $leg['implied_probability']
                                        : null;
                                @endphp
                                <tr>
                                    <td class="px-4 py-3 font-mono text-[9px] text-slate-500">{{ $index + 1 }}</td>
                                    <td class="px-3 py-3">
                                        <p class="text-[11px] font-semibold text-slate-200">{{ $leg['fixture'] }}</p>
                                        <p class="mt-0.5 text-[8px] text-slate-500">
                                            {{ $leg['league'] ?: 'Competition' }}
                                            @if ($leg['kickoff']) · {{ \Illuminate\Support\Carbon::parse($leg['kickoff'])->format('D j M, H:i') }}@endif
                                        </p>
                                    </td>
                                    <td class="px-3 py-3">
                                        <p class="text-[10px] font-medium text-slate-300">{{ $leg['outcome'] ?: '—' }}</p>
                                        <p class="mt-0.5 text-[8px] text-slate-500">
                                            {{ $leg['market'] ?: '—' }}
                                            @if ($leg['odds'])
                                                · <span class="font-mono text-slate-400">{{ number_format((float) $leg['odds'], 2) }} odds</span>
                                            @endif
                                        </p>
                                    </td>
                                    <td class="px-3 py-3 text-right font-mono text-[10px] text-slate-400">{{ $leg['odds'] ? number_format((float) $leg['odds'], 2) : '—' }}</td>
                                    <td class="px-3 py-3 text-right">
                                        @if ($leg['model_probability'] !== null)
                                            <p class="text-[11px] font-bold text-[#1d7047]">{{ number_format((float) $leg['model_probability'], 1) }}%</p>
                                            <p class="text-[7px] font-bold uppercase tracking-[0.05em] text-[#1d7047]">model</p>
                                            @if ($leg['low_data'] ?? false)
                                                <p class="text-[7px] font-bold uppercase tracking-[0.05em] text-[#8a6b2a]" title="At least one team has almost no match history, so this leans on league averages.">thin data</p>
                                            @endif
                                        @else
                                            <p class="text-[10px] text-slate-400">—</p>
                                            @if ($leg['requires_components'] ?? false)
                                                <p class="text-[7px] font-bold uppercase tracking-[0.05em] text-[#8a6b2a]" title="BetBuilder is a same-game multi. Paste or expand its component selections to score the combo.">components needed</p>
                                            @elseif ($leg['fixture_id'] !== null)
                                                <p class="text-[7px] font-bold uppercase tracking-[0.05em] text-slate-500" title="Betly models match markets only. Combo and player-prop legs stay at the bookmaker price.">odds only</p>
                                            @else
                                                <p class="text-[7px] font-bold uppercase tracking-[0.05em] text-slate-500" title="This fixture is not covered by Betly's football feed, so only the bookmaker price is available.">Not covered</p>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        @if ($leg['implied_probability'] !== null)
                                            <p class="text-[11px] font-semibold text-slate-400">{{ number_format((float) $leg['implied_probability'], 1) }}%</p>
                                            <p class="text-[7px] font-bold uppercase tracking-[0.05em] text-slate-500">implied</p>
                                        @else
                                            <p class="text-[10px] text-slate-400">—</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        @if ($edge !== null)
                                            <p class="text-[10px] font-bold {{ $edge > 0 ? 'text-[#1d7047]' : ($edge < 0 ? 'text-rose-400' : 'text-slate-400') }}">
                                                {{ $edge > 0 ? '+' : '' }}{{ number_format($edge, 1) }}%
                                            </p>
                                        @else
                                            <p class="text-[10px] text-slate-400">—</p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if (! empty($result['suggestions']))
                <div class="surface mt-4 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#eef1ec] px-4 py-3">
                        <div>
                            <h2 class="font-display text-[16px] font-bold text-white">Model's pick for each game</h2>
                            <p class="mt-0.5 text-[9px] text-slate-500">The market that best fits each game, ranked by the model's probability. A high probability is still not a guarantee.</p>
                        </div>
                        <span class="rounded-full bg-[#edf4ee] px-2.5 py-1 text-[9px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">{{ count($result['suggestions']) }} games</span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left" style="min-width: 920px;">
                            <thead class="bg-[#fbfcfa] text-[8px] uppercase tracking-[0.08em] text-slate-500">
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Game</th>
                                    <th class="px-3 py-2 font-semibold">Suggested market</th>
                                    <th class="px-3 py-2 font-semibold">Pick</th>
                                    <th class="px-3 py-2 text-right font-semibold">Model</th>
                                    <th class="px-3 py-2 text-right font-semibold">Fair odds</th>
                                    <th class="px-3 py-2 text-right font-semibold">Your leg</th>
                                    <th class="px-3 py-2 text-right font-semibold">Add</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#f1f4ef]">
                                @foreach ($result['suggestions'] as $suggestion)
                                    <tr>
                                        <td class="px-4 py-3">
                                            <p class="text-[11px] font-semibold text-slate-200">{{ $suggestion['fixture'] }}</p>
                                            @if (! empty($suggestion['kickoff']))
                                                <p class="mt-0.5 text-[8px] text-slate-500">{{ \Illuminate\Support\Carbon::parse($suggestion['kickoff'])->format('D j M, H:i') }}</p>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 text-[10px] text-slate-400">{{ $suggestion['market'] }}</td>
                                        <td class="px-3 py-3">
                                            <span class="text-[10px] font-medium text-slate-300">{{ $suggestion['outcome'] }}</span>
                                            @if ($suggestion['is_current'])
                                                <span class="ml-1 rounded-full bg-[#edf4ee] px-1.5 py-0.5 text-[7px] font-bold uppercase tracking-[0.04em] text-[#1d7047]">your pick</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 text-right">
                                            <p class="text-[11px] font-bold {{ $suggestion['probability'] >= 75 ? 'text-[#1d7047]' : ($suggestion['probability'] >= 65 ? 'text-[#8a6b2a]' : 'text-slate-300') }}">{{ number_format($suggestion['probability'], 1) }}%</p>
                                            <span class="text-[7px] font-bold uppercase tracking-[0.06em] {{ $suggestion['strength']['tone'] === 'emerald' ? 'text-[#1d7047]' : ($suggestion['strength']['tone'] === 'amber' ? 'text-[#8a6b2a]' : 'text-slate-500') }}">{{ $suggestion['strength']['label'] }}</span>
                                        </td>
                                        <td class="px-3 py-3 text-right font-mono text-[10px] text-slate-400">{{ $suggestion['fair_odds'] ? number_format($suggestion['fair_odds'], 2) : '—' }}</td>
                                        <td class="px-3 py-3 text-right font-mono text-[10px] {{ $suggestion['is_current'] ? 'text-[#1d7047]' : 'text-slate-500' }}">
                                            {{ $suggestion['current_probability'] !== null ? number_format($suggestion['current_probability'], 1).'%' : '—' }}
                                        </td>
                                        <td class="px-3 py-3 text-right">
                                            @if ($suggestion['can_add'])
                                                @if (! $accountHasPremium && ! in_array($suggestion['market_code'], $freeMarkets, true))
                                                    <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 rounded-md border border-[#d9ded7] bg-[#f7f7f2] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]" title="Unlock this market with Pro">
                                                        <i data-lucide="lock" class="h-2.5 w-2.5"></i> Pro
                                                    </a>
                                                @else
                                                    <form method="POST" action="{{ route('builder.add', $suggestion['prediction_id']) }}" data-builder-add>
                                                        @csrf
                                                        <button type="submit" class="inline-flex items-center gap-1 rounded-md border border-[#cfe0d4] bg-[#f5faf6] px-2 py-1 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047] transition hover:border-[#1f7a4d] hover:bg-[#e9f3ec]" title="Add {{ $suggestion['outcome'] }} to builder">
                                                            <i data-lucide="plus" class="h-2.5 w-2.5"></i> Add
                                                        </button>
                                                    </form>
                                                @endif
                                            @else
                                                <span class="text-[9px] text-slate-500">Closed</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($result['flags'])
                <div class="surface mt-4 p-5">
                    <h2 class="font-display text-[16px] font-bold text-white">What stands out</h2>
                    <ul class="mt-3 space-y-2">
                        @foreach ($result['flags'] as $flag)
                            <li class="flex items-start gap-2 text-[10px] leading-relaxed text-slate-500">
                                <i data-lucide="triangle-alert" class="mt-0.5 h-3 w-3 shrink-0 text-[#8a6b2a]"></i>
                                <span>{{ $flag }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($unmatched)
                <div class="surface mt-4 p-5">
                    <h2 class="font-display text-[16px] font-bold text-white">Not in the model dataset</h2>
                    <ul class="mt-2 space-y-1 text-[9px] leading-relaxed text-slate-500">
                        @foreach ($unmatched as $missing)
                            <li>· {{ $missing }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mt-4 grid gap-4 lg:grid-cols-2">
                <div class="surface p-5">
                    <h2 class="font-display text-[16px] font-bold text-white">How to read this</h2>
                    <ul class="mt-3 space-y-2 text-[10px] leading-relaxed text-slate-500">
                        <li><span class="font-semibold text-slate-200">Model</span> — Betly's probability for that leg.</li>
                        <li><span class="font-semibold text-slate-200">Implied</span> — the bookmaker's price converted to a percentage (100 ÷ odds).</li>
                        <li><span class="font-semibold text-slate-200">Edge</span> — model minus implied. Positive means the model is more bullish than the market; negative means the market is more confident.</li>
                        <li><span class="font-semibold text-slate-200">Model combo</span> — shown only when every leg is model-scored. Otherwise the combined figure is market-implied.</li>
                    </ul>
                </div>

                <div class="rounded-xl border border-[#dce7dd] bg-[#edf4ee] p-5">
                    <p class="text-[9px] font-bold uppercase tracking-[0.08em] text-[#1d7047]">Want more markets?</p>
                    <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">Pro unlocks every market, value indicators and a 20-leg slip from ₦5,000/week.</p>
                    <a href="{{ route('pricing') }}" class="mt-2 inline-flex items-center gap-1 text-[9px] font-semibold text-[#1d7047] hover:underline">Compare plans <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                </div>
            </div>
        @else
            <div class="mt-4 grid gap-4 lg:grid-cols-3">
                <div class="surface p-5">
                    <div class="flex items-center gap-2">
                        <i data-lucide="scan-search" class="h-4 w-4 text-[#1d7047]"></i>
                        <h2 class="font-display text-[16px] font-bold text-white">How it works</h2>
                    </div>
                    <ol class="mt-3 space-y-2.5 text-[10px] leading-relaxed text-slate-500">
                        <li class="flex gap-2"><span class="font-mono text-[9px] font-bold text-[#1d7047]">01</span><span>Enter the booking code and choose the bookmaker.</span></li>
                        <li class="flex gap-2"><span class="font-mono text-[9px] font-bold text-[#1d7047]">02</span><span>Betly resolves every game on the slip.</span></li>
                        <li class="flex gap-2"><span class="font-mono text-[9px] font-bold text-[#1d7047]">03</span><span>Each leg is scored with the model and the bookmaker-implied probability.</span></li>
                    </ol>
                </div>

                <div class="surface p-5">
                    <h2 class="font-display text-[16px] font-bold text-white">What the numbers mean</h2>
                    <ul class="mt-3 space-y-2 text-[10px] leading-relaxed text-slate-500">
                        <li><span class="font-semibold text-slate-200">Model</span> — Betly's probability for that leg.</li>
                        <li><span class="font-semibold text-slate-200">Implied</span> — the bookmaker's odds as a percentage.</li>
                        <li><span class="font-semibold text-slate-200">Edge</span> — model minus implied.</li>
                    </ul>
                </div>

                <div class="rounded-xl border border-[#dce7dd] bg-[#edf4ee] p-5">
                    <p class="text-[9px] font-bold uppercase tracking-[0.08em] text-[#1d7047]">Built for real codes</p>
                    <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">SportyBet and BetKing read automatically. Bet9ja and other books can be wired through a lookup endpoint, or you can paste the slip text.</p>
                    <a href="{{ route('pricing') }}" class="mt-2 inline-flex items-center gap-1 text-[9px] font-semibold text-[#1d7047] hover:underline">See plans <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
@endpush
