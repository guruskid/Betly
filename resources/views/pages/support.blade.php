@extends('layouts.app')

@section('title', 'Support & contact — Betly')
@section('description', 'Get help with your Betly account, bookmaker codes, plans, notifications or data requests. Contact the Betly support team.')

@include('partials.meta')

@section('content')
    <section class="relative border-b border-white/[0.07]">
        <div class="pointer-events-none absolute inset-0 grid-glow opacity-20"></div>
        <div class="shell relative py-14 sm:py-20">
            <div class="max-w-3xl">
                <span class="grid h-12 min-w-12 place-items-center rounded-xl border border-electric-400/30 bg-electric-500/10 text-electric-300">
                    <i data-lucide="life-buoy" class="h-6 w-6"></i>
                </span>
                <p class="kicker mt-5"><span class="h-px w-6 bg-electric-400/60"></span> Support & contact</p>
                <h1 class="mt-3 font-display text-[40px] font-bold leading-tight tracking-tight text-white sm:text-5xl">We are here to <span class="text-electric-300">help.</span></h1>
                <p class="mt-5 text-base leading-relaxed text-slate-400">
                    Questions about your account, a bookmaker code, a plan or your data? Email the Betly support team and include the address on your account so we can find you quickly.
                </p>
                <div class="mt-7 flex flex-wrap items-center gap-3">
                    <a href="mailto:{{ $supportEmail }}" class="btn-primary">
                        <i data-lucide="mail" class="h-4 w-4"></i> {{ $supportEmail }}
                    </a>
                    <a href="{{ route('how-it-works') }}" class="btn-secondary">
                        How our model works <i data-lucide="arrow-right" class="h-4 w-4"></i>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section class="shell py-12">
        <div class="grid gap-6 lg:grid-cols-[1.1fr_0.9fr]">
            <div class="space-y-6">
                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">What we can help with</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ([
                            ['Account & access', 'Sign-in, verification links, sessions, notifications and profile changes.'],
                            ['Bookmaker codes', 'A code that will not load, a market that is missing, or help with the manual transfer list.'],
                            ['Plans & billing', 'Subscription status, renewal questions and receipts handled by our payment provider.'],
                            ['Data requests', 'Access, correction, deletion or export requests under the Nigeria Data Protection Act 2023.'],
                        ] as $topic)
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-4">
                                <p class="text-xs font-bold text-electric-300">{{ $topic[0] }}</p>
                                <p class="mt-1.5 text-[11px] leading-relaxed text-slate-500">{{ $topic[1] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">What to include</h2>
                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-slate-400">
                        @foreach ([
                            'The email address on your Betly account.',
                            'The page or feature you were using and what you expected to happen.',
                            'The fixture, market and outcome for a bookmaker-code issue, plus the bookmaker name.',
                            'A screenshot if it helps explain the problem — never send your password or card details.',
                        ] as $item)
                            <li class="flex gap-2.5"><i data-lucide="check" class="mt-1 h-3.5 w-3.5 shrink-0 text-electric-400"></i><span>{{ $item }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-[11px] leading-relaxed text-slate-500">
                        Betly cannot place, settle or withdraw a bet on your behalf. For a stake, withdrawal or account issue with a bookmaker, contact that bookmaker directly.
                    </p>
                </div>

                <div class="surface border-sky-400/15 bg-sky-500/[0.035] p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Before you email</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Most booking-code problems fix themselves within a minute. If SportyBet or another bookmaker is limiting requests, wait a minute and try generating the code again. Started fixtures are intentionally removed from prediction tables and moved to the live scoreboard.
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a href="{{ route('live.index') }}" class="btn-secondary btn-sm">Live scores</a>
                        <a href="{{ route('bookmakers.index') }}" class="btn-secondary btn-sm">Bookmaker codes</a>
                        <a href="{{ route('pricing') }}" class="btn-secondary btn-sm">Plans & pricing</a>
                    </div>
                </div>
            </div>

            <aside class="space-y-4">
                <div class="surface p-6">
                    <div class="flex items-center gap-2">
                        <i data-lucide="mail" class="h-4 w-4 text-sky-300"></i>
                        <p class="text-xs font-semibold text-white">Email support</p>
                    </div>
                    <p class="mt-2 text-[11px] leading-relaxed text-slate-500">
                        One address for account, code and data questions:
                        <a href="mailto:{{ $supportEmail }}" class="font-semibold text-slate-300 hover:text-white">{{ $supportEmail }}</a>.
                    </p>
                </div>

                <div class="surface p-6">
                    <div class="flex items-center gap-2">
                        <i data-lucide="book-open" class="h-4 w-4 text-electric-300"></i>
                        <p class="text-xs font-semibold text-white">Useful reading</p>
                    </div>
                    <div class="mt-3 space-y-2">
                        <a href="{{ route('how-it-works') }}" class="flex items-center justify-between text-[11px] text-slate-400 hover:text-white">How our model works <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                        <a href="{{ route('responsible-gambling') }}" class="flex items-center justify-between text-[11px] text-slate-400 hover:text-white">Responsible gambling <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                        <a href="{{ route('privacy') }}" class="flex items-center justify-between text-[11px] text-slate-400 hover:text-white">Privacy & data protection <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                    </div>
                </div>

                <div class="rounded-2xl border border-rose-400/20 bg-rose-500/[0.04] p-6">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-[9px] uppercase tracking-[0.14em] text-rose-300">18+</span>
                        <p class="font-mono text-[9px] uppercase tracking-[0.14em] text-rose-300">Need safer-play help?</p>
                    </div>
                    <p class="mt-3 text-[11px] leading-relaxed text-slate-400">
                        If gambling is no longer fun, use the support resources on our responsible gambling page or contact a qualified support service.
                    </p>
                    <a href="{{ route('responsible-gambling') }}" class="mt-3 inline-flex items-center gap-1 text-[11px] font-semibold text-rose-300 hover:text-rose-200">Support resources <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                </div>
            </aside>
        </div>
    </section>
@endsection
