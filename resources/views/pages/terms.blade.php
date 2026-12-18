@extends('layouts.app')

@section('title', 'Terms of Service — Betly')
@section('description', 'The plain-language agreement for using Betly: who can use it, what it is, plans simply explained, fair use and how to close your account.')

@include('partials.meta')

@section('content')
    <section class="relative border-b border-white/[0.07]">
        <div class="pointer-events-none absolute inset-0 grid-glow opacity-20"></div>
        <div class="shell relative py-14 sm:py-20">
            <div class="max-w-3xl">
                <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Legal</p>
                <h1 class="mt-3 font-display text-[40px] font-bold leading-tight tracking-tight text-white sm:text-5xl">Terms, <span class="text-electric-300">in plain words.</span></h1>
                <p class="mt-5 text-base leading-relaxed text-slate-400">
                    These are the rules for using Betly. They are written to be read, not to be survived. If something here is unclear, ask us before you sign up or pay.
                </p>
                <p class="mt-3 font-mono text-[10px] uppercase tracking-[0.12em] text-slate-500">Last updated 14 December 2026</p>
            </div>
        </div>
    </section>

    <section class="shell py-12">
        <div class="grid gap-6 lg:grid-cols-[1.15fr_0.85fr]">
            <div class="space-y-6">
                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">The short version</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ([
                            ['You must be 18 or older', 'Betly is a football analytics service for adults. Use it only where that is legal for you.'],
                            ['We are not a bookmaker', 'We do not take stakes, hold your money or pay winnings. Bets happen at your bookmaker, under their rules.'],
                            ['Probabilities are estimates', 'Our numbers are the model\'s best guess, not a promise. A likely pick can still lose.'],
                            ['A code is not a bet', 'A booking code only moves your selections to the bookmaker. Nothing is staked until you place it.'],
                            ['You can leave any time', 'Turn off auto-renew or delete your account whenever you want.'],
                        ] as $point)
                            <div class="flex gap-3 rounded-xl border border-white/[0.06] bg-white/[0.02] p-4">
                                <i data-lucide="check" class="mt-0.5 h-4 w-4 shrink-0 text-electric-300"></i>
                                <div>
                                    <p class="text-xs font-semibold text-white">{{ $point[0] }}</p>
                                    <p class="mt-1 text-[11px] leading-relaxed text-slate-500">{{ $point[1] }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Using Betly</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        By creating an account or using the site or app, you accept these terms. If you do not accept them, please do not use Betly.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We update these terms when the product changes. The new version appears on this page with a new date, and using Betly after that means you accept it.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">What Betly is</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Betly studies football matches and publishes probabilities, fair-odds estimates and short explanations. It also helps you turn those picks into booking codes at licensed bookmakers.
                    </p>
                    <div class="mt-4 rounded-xl border border-rose-400/25 bg-rose-400/[0.04] p-4">
                        <p class="text-xs font-semibold text-rose-200">Betly is not a bookmaker.</p>
                        <p class="mt-1.5 text-[11px] leading-relaxed text-slate-400">
                            We do not accept stakes, hold customer funds or take a share of winnings. Every bet is between you and your bookmaker, on their terms, at your own risk.
                        </p>
                    </div>
                    <p class="mt-4 text-sm leading-relaxed text-slate-400">
                        High model confidence is not a guarantee. Past accuracy does not predict the next result, and no one — including us — can promise a win.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Your account</h2>
                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-slate-400">
                        @foreach ([
                            'Use your real details and keep your password to yourself.',
                            'One account per person. Do not share access or resell it.',
                            'We allow one active session at a time, so signing in elsewhere ends the other one.',
                            'Tell us straight away if you think someone else has your account.',
                            'Anything done through your account is treated as you.',
                        ] as $rule)
                            <li class="flex gap-2.5"><i data-lucide="check" class="mt-1 h-3.5 w-3.5 shrink-0 text-electric-400"></i><span>{{ $rule }}</span></li>
                        @endforeach
                    </ul>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Plans and payments</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-3">
                        @foreach ([
                            ['Free', '₦0', 'Three markets, three slip selections'],
                            ['Pro Weekly', '₦5,000', 'All markets, 20 slip selections'],
                            ['Pro Monthly', '₦15,000', 'All markets, 20 slip selections'],
                            ['Pro Yearly', '₦120,000', 'All markets, 20 slip selections'],
                        ] as $plan)
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-4">
                                <p class="text-xs font-bold text-electric-300">{{ $plan[0] }}</p>
                                <p class="mt-1 font-display text-lg font-bold text-white">{{ $plan[1] }}</p>
                                <p class="mt-1 text-[10px] leading-relaxed text-slate-500">{{ $plan[2] }}</p>
                            </div>
                        @endforeach
                    </div>
                    <ul class="mt-5 space-y-2.5 text-sm leading-relaxed text-slate-400">
                        @foreach ([
                            'Prices are in naira and include any taxes unless we say otherwise.',
                            'Pro renews automatically through our payment provider until you switch auto-renew off.',
                            'Switching auto-renew off keeps your access until the end of the period you already paid for. It is not a refund.',
                            'Moving between paid plans starts immediately. We do not refund or part-refund the old plan.',
                            'If a renewal fails, Pro may pause until payment goes through.',
                            'If we change prices, you keep the period you paid for and the new price applies from your next renewal.',
                        ] as $billing)
                            <li class="flex gap-2.5"><i data-lucide="check" class="mt-1 h-3.5 w-3.5 shrink-0 text-electric-400"></i><span>{{ $billing }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-[11px] leading-relaxed text-slate-500">
                        Payments are handled by our payment partners. Card details are entered on their secure pages and are never stored by Betly. Billing questions: <a href="mailto:{{ $supportEmail }}" class="font-semibold text-electric-300 hover:text-electric-200">{{ $supportEmail }}</a>.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Fair use</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">Please do not:</p>
                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-slate-400">
                        @foreach ([
                            'Copy, scrape or bulk-download predictions and odds.',
                            'Resell or republish Betly data or model output without permission.',
                            'Get around plan limits, market locks or trials.',
                            'Attack, overload or probe the service for weaknesses.',
                            'Use Betly to break the law, including promoting unlicensed gambling.',
                        ] as $limit)
                            <li class="flex gap-2.5"><i data-lucide="x" class="mt-1 h-3.5 w-3.5 shrink-0 text-rose-300"></i><span>{{ $limit }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-[11px] leading-relaxed text-slate-500">
                        If an account breaks these rules we may slow it down, pause it or close it.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Predictions, codes and other sites</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Fixtures, odds and results come from third-party providers, and codes are created on bookmaker platforms. We try to keep everything accurate and current, but we cannot promise it always will be.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Bookmakers can change, suspend or void a market under their own rules. Check the code and the terms on their site before you stake anything.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Some links lead to other websites. Their content, availability and practices are theirs, not ours.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">What is ours</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        The Betly name, design, model and written analysis belong to Betly. While you have a plan, you may use the service for your own personal, non-commercial use. Everything else stays ours.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Club names, crests and bookmaker logos belong to their owners and appear here only to identify a match or a bookmaker.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">When things go wrong</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We work to keep Betly running, but maintenance, provider outages or network trouble can interrupt it. We may add, change or pause features.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        If something breaks on our side and a paid feature is unavailable for a long time, contact support and we will look at your case fairly.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Betly is not responsible for lost profits or losses that follow from a betting decision you made. Our total responsibility for any claim is limited to what you paid us in the three months before it. Nothing here removes rights the law gives you and we cannot take away.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Closing your account</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        You can stop using Betly whenever you like and ask us to delete your account. In the app: Account → Delete account. Deletion ends access, including any paid time left, and removes your personal data except records we must keep for accounting, security or the law.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We may suspend or close an account that breaks these terms, looks unsafe, or is used unlawfully. Where we can, we will tell you why.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Questions</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        These terms follow the laws of the Federal Republic of Nigeria. If you have a concern, write to us first and we will try to sort it out; after that, Nigerian courts apply, unless the law where you live gives you stronger consumer rights.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Email <a href="mailto:{{ $supportEmail }}" class="font-semibold text-electric-300 hover:text-electric-200">{{ $supportEmail }}</a>, or see
                        <a href="{{ route('responsible-gambling') }}" class="font-semibold text-electric-300 hover:text-electric-200">safer play</a> if gambling is worrying you.
                    </p>
                </div>
            </div>

            <aside class="space-y-4">
                <div class="surface p-5">
                    <p class="font-mono text-[9px] uppercase tracking-[0.14em] text-slate-500">On this page</p>
                    <ul class="mt-3 space-y-2 text-[11px] text-slate-400">
                        @foreach ([
                            'The short version',
                            'Using Betly',
                            'What Betly is',
                            'Your account',
                            'Plans and payments',
                            'Fair use',
                            'Predictions, codes and other sites',
                            'What is ours',
                            'When things go wrong',
                            'Closing your account',
                            'Questions',
                        ] as $index => $heading)
                            <li class="flex gap-2"><span class="font-mono text-slate-600">{{ $index + 1 }}.</span><span>{{ $heading }}</span></li>
                        @endforeach
                    </ul>
                </div>

                <div class="rounded-xl border border-rose-400/25 bg-rose-400/[0.04] p-5">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-[9px] uppercase tracking-[0.14em] text-rose-300">18+</span>
                        <p class="font-mono text-[9px] uppercase tracking-[0.14em] text-rose-300">Play within your means</p>
                    </div>
                    <p class="mt-3 text-[11px] leading-relaxed text-slate-400">
                        Betly does not accept stakes. If gambling stops being fun, stop. Support is available through our responsible-play resources.
                    </p>
                </div>

                <div class="surface p-5">
                    <p class="font-mono text-[9px] uppercase tracking-[0.14em] text-slate-500">Related</p>
                    <ul class="mt-3 space-y-2 text-[11px]">
                        <li><a href="{{ route('privacy') }}" class="text-electric-300 hover:text-electric-200">Privacy & data protection</a></li>
                        <li><a href="{{ route('responsible-gambling') }}" class="text-electric-300 hover:text-electric-200">Responsible gambling</a></li>
                        <li><a href="{{ route('support') }}" class="text-electric-300 hover:text-electric-200">Support & contact</a></li>
                    </ul>
                </div>
            </aside>
        </div>
    </section>
@endsection
