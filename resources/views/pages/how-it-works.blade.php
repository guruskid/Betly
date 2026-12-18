@extends('layouts.app')

@section('title', 'How the Betly prediction model works')
@section('description', 'A transparent breakdown of our Dixon–Coles goal model, XGBoost calibration, data inputs, confidence classes and limitations.')

@include('partials.meta')

@section('content')
    <section class="relative border-b border-white/[0.07]">
        <div class="pointer-events-none absolute inset-0 grid-glow opacity-30"></div>
        <div class="shell relative py-14 sm:py-20">
            <div class="max-w-3xl">
                <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Methodology</p>
                <h1 class="mt-4 font-display text-[40px] font-bold leading-tight tracking-tight text-white sm:text-5xl">No crystal ball. <span class="text-gradient-green">A probability model.</span></h1>
                <p class="mt-5 text-base leading-relaxed text-slate-400">
                    Betly estimates the distribution of goals in a football match, then derives every market from that same distribution. This page explains exactly what goes in, how probabilities are produced, and where the model can fail.
                </p>
            </div>
            <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ([
                    ['label' => 'Model family', 'value' => 'Dixon–Coles'],
                    ['label' => 'Calibration', 'value' => 'XGBoost'],
                    ['label' => 'Markets', 'value' => '14'],
                    ['label' => 'Settled picks', 'value' => number_format($overview['total'])],
                ] as $item)
                    <div class="surface p-4">
                        <p class="text-[9px] uppercase tracking-[0.16em] text-slate-500">{{ $item['label'] }}</p>
                        <p class="mt-1.5 font-display text-[14px] font-bold text-white">{{ $item['value'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="shell py-12">
        <div class="grid gap-8 lg:grid-cols-[1fr_0.85fr] lg:items-start">
            <div class="space-y-6">
                <div class="surface p-6 sm:p-8">
                    <p class="kicker"><i data-lucide="database" class="h-3.5 w-3.5"></i> 01 · Inputs</p>
                    <h2 class="mt-2 font-display text-[25px] font-bold text-white">What the model reads</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-400">Features are computed only from matches played before kick-off. No result from the fixture itself enters the prediction.</p>
                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        @foreach ([
                            ['Form', 'Wins, draws, losses and points per game across recent matches.', 'activity'],
                            ['Goals', 'Scored and conceded totals, split by home and away.', 'goal'],
                            ['Attack & defence', 'Rates shrunk toward league baselines to control small samples.', 'target'],
                            ['xG', 'Expected goals and expected goals against where the provider supplies them.', 'crosshair'],
                            ['Home advantage', 'League-specific home and away goal baselines.', 'home'],
                            ['Standings & H2H', 'League position plus historical head-to-head goal context.', 'trophy'],
                            ['Availability', 'Injury counts where reliable provider data exists.', 'shield-alert'],
                            ['Rest & schedule', 'Days since the previous recorded match.', 'calendar-days'],
                        ] as $input)
                            <div class="rounded-xl border border-white/[0.06] bg-white/[0.025] p-3.5">
                                <i data-lucide="{{ $input[2] }}" class="h-4 w-4 text-electric-300"></i>
                                <p class="mt-2 text-xs font-semibold text-white">{{ $input[0] }}</p>
                                <p class="mt-1 text-[10px] leading-relaxed text-slate-500">{{ $input[1] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="surface p-6 sm:p-8">
                    <p class="kicker"><i data-lucide="target" class="h-3.5 w-3.5"></i> 02 · Goal expectancy</p>
                    <h2 class="mt-2 font-display text-[25px] font-bold text-white">From team strength to expected goals</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-400">
                        A side's scoring rate is divided by the league baseline and shrunk toward 1 using a prior weight. The opponent's concession rate does the same. Those multipliers produce a home and away goal expectancy.
                    </p>
                    <div class="mt-5 rounded-xl border border-white/[0.07] bg-ink-900/70 p-5 font-mono text-xs text-slate-300">
                        <p>λ<sub>home</sub> = league_home_avg × attack<sub>home</sub> × defence<sub>away</sub></p>
                        <p class="mt-2">λ<sub>away</sub> = league_away_avg × attack<sub>away</sub> × defence<sub>home</sub></p>
                    </div>
                    <p class="mt-4 text-xs leading-relaxed text-slate-500">
                        A Dixon–Coles low-score correction adjusts the 0–0, 1–0, 0–1 and 1–1 cells, because real football has more draws than independent Poisson models imply. The resulting matrix is normalised to sum to exactly 100%.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <p class="kicker"><i data-lucide="cpu" class="h-3.5 w-3.5"></i> 03 · Calibration</p>
                    <h2 class="mt-2 font-display text-[25px] font-bold text-white">Machine learning with a guardrail</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-400">
                        XGBoost regressors estimate home and away goals; a classifier estimates the 1X2 distribution. The engine evaluates them on a time-ordered validation split and computes log loss and MAE against the Poisson baseline.
                    </p>
                    <div class="mt-4 rounded-xl border border-electric-400/15 bg-electric-400/[0.05] p-4">
                        <p class="text-xs font-semibold text-electric-200">Blend rule</p>
                        <p class="mt-1 text-[11px] leading-relaxed text-slate-400">The ML output is blended only when it improves validation error. If the statistical baseline is better, its weight stays at zero. This prevents a small or noisy sample from degrading the model.</p>
                    </div>
                    <p class="mt-4 text-xs leading-relaxed text-slate-500">
                        Until the calibration sample crosses the configured minimum, every prediction is labelled <span class="text-amber-300">experimental</span>. That label is not decorative: it means the validation history is not yet large enough for confident calibration.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <p class="kicker"><i data-lucide="layers" class="h-3.5 w-3.5"></i> 04 · Markets</p>
                    <h2 class="mt-2 font-display text-[25px] font-bold text-white">One matrix, consistent markets</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-400">Markets are not generated independently. They are sums over the same adjusted score matrix, so double chance always reconciles with 1X2, and correct-score probabilities are the cells that produce the result market.</p>
                    <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach (['1X2', 'Double chance', 'Draw no bet', 'Over/under', 'BTTS', 'Half-time', 'HT/FT', 'Correct score', 'Corners*', 'Cards*'] as $market)
                            <span class="rounded-lg border border-white/[0.06] bg-white/[0.02] px-2.5 py-2 text-center text-[10px] font-medium text-slate-400">{{ $market }}</span>
                        @endforeach
                    </div>
                    <p class="mt-3 text-[10px] text-slate-600">*Corners and cards are only published when both teams have reliable recent statistics. Otherwise the market is omitted rather than guessed.</p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <p class="kicker"><i data-lucide="gauge" class="h-3.5 w-3.5"></i> 05 · Confidence</p>
                    <h2 class="mt-2 font-display text-[25px] font-bold text-white">What High, Medium and Low mean</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ([
                            ['High', 'The probability is strong relative to the number of outcomes in that market, and the underlying sample is adequate.', 'border-electric-400/20 bg-electric-400/[0.05] text-electric-300'],
                            ['Medium', 'A genuine model lean, but with meaningful uncertainty or a smaller sample.', 'border-amber-400/20 bg-amber-400/[0.05] text-amber-300'],
                            ['Low', 'A wide outcome set, a thin edge, or incomplete data. Treat the number as weak evidence.', 'border-white/10 bg-white/[0.03] text-slate-300'],
                        ] as $level)
                            <div class="rounded-xl border p-4 {{ $level[2] }}">
                                <p class="text-xs font-bold">{{ $level[0] }}</p>
                                <p class="mt-1 text-[11px] leading-relaxed text-slate-400">{{ $level[1] }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-4 text-xs leading-relaxed text-slate-500">A confidence class is not a win guarantee. A High pick at 70% still loses roughly three times in ten over a large sample.</p>
                </div>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24">
                <div class="surface border-amber-400/15 bg-amber-400/[0.04] p-5">
                    <div class="flex items-center gap-2">
                        <i data-lucide="triangle-alert" class="h-4 w-4 text-amber-300"></i>
                        <p class="text-xs font-semibold text-amber-200">Known limitations</p>
                    </div>
                    <ul class="mt-3 space-y-2 text-[11px] leading-relaxed text-slate-400">
                        <li>• Football is low-scoring and inherently noisy; even strong favourites lose.</li>
                        <li>• Late team news, injuries and motivation are not always captured.</li>
                        <li>• Referee and weather effects are not modelled.</li>
                        <li>• Provider data gaps can reduce feature quality.</li>
                        <li>• Past accuracy does not guarantee future performance.</li>
                    </ul>
                </div>

                <div class="surface p-5">
                    <p class="text-xs font-semibold text-white">Integrity rules</p>
                    <div class="mt-3 space-y-3 text-[11px] leading-relaxed text-slate-400">
                        <p class="flex gap-2"><i data-lucide="lock" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-electric-400"></i> Predictions lock at kick-off.</p>
                        <p class="flex gap-2"><i data-lucide="file-text" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-electric-400"></i> Settled picks are archived as immutable snapshots.</p>
                        <p class="flex gap-2"><i data-lucide="scale" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-electric-400"></i> Void outcomes are excluded from accuracy.</p>
                        <p class="flex gap-2"><i data-lucide="shield-check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-electric-400"></i> Bookmaker codes are never fabricated.</p>
                    </div>
                    <a href="{{ route('results.index') }}" class="btn-secondary btn-sm mt-4 w-full">See verified results</a>
                </div>

                <div class="rounded-2xl border border-rose-400/15 bg-rose-500/[0.04] p-5">
                    <div class="flex items-center gap-2">
                        <span class="grid h-6 min-w-6 place-items-center rounded-md border border-rose-400/30 bg-rose-500/10 text-[9px] font-bold text-rose-300">18+</span>
                        <p class="text-xs font-semibold text-rose-200">Responsible use</p>
                    </div>
                    <p class="mt-2 text-[11px] leading-relaxed text-slate-400">This is an analytics tool, not financial advice or a guaranteed income stream. Never chase losses.</p>
                    <a href="{{ route('responsible-gambling') }}" class="mt-3 inline-flex items-center gap-1 text-[11px] font-semibold text-rose-300 hover:text-rose-200">Get support <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                </div>
            </aside>
        </div>
    </section>
@endsection
