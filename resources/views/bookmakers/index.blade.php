@extends('layouts.app')

@section('title', 'SportyBet, Bet9ja & BetKing Booking Codes — Betly')
@section('description', 'How Betly creates SportyBet, Bet9ja and BetKing betting slips and booking codes — verified by each bookmaker, or a copy-ready manual list if unavailable.')

@php
    $faqs = [
        [
            'question' => 'Does Betly generate real SportyBet, Bet9ja and BetKing booking codes?',
            'answer' => 'When the bookmaker confirms the selections through its own booking flow, Betly displays the confirmed code. If the bookmaker is not listing a selection, Betly gives you a copy-ready manual transfer list instead.',
        ],
        [
            'question' => 'What happens if a bookmaker cannot create a code?',
            'answer' => 'You receive a clear list of selections to copy into the bookmaker app, labelled as a manual transfer. Betly never invents or imitates a booking code.',
        ],
        [
            'question' => 'Is a booking code the same as placing a bet?',
            'answer' => 'No. A booking code only loads the selections into the bookmaker slip. You still choose your stake and confirm the bet inside the bookmaker app or website.',
        ],
        [
            'question' => 'Which bookmakers does Betly support?',
            'answer' => 'Betly prepares slips for SportyBet, Bet9ja and BetKing. Availability of a specific market can vary by bookmaker and match, so the builder flags unsupported selections before you create a slip.',
        ],
    ];
@endphp

@include('partials.meta', [
    'structuredData' => \App\Support\SeoStructuredData::faq($faqs),
])

@section('content')
    <section class="relative border-b border-white/[0.07]">
        <div class="pointer-events-none absolute inset-0 grid-glow opacity-25"></div>
        <div class="shell relative py-12 sm:py-16">
            <div class="max-w-3xl">
                <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Bookmaker integrations</p>
                <h1 class="mt-3 font-display text-[30px] font-bold tracking-tight text-white sm:text-4xl">Real codes. Or an honest manual fallback.</h1>
                <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-400">
                    Create a selection list, choose a bookmaker, and let Betly request the code. Bet9ja, BetKing and SportyBet codes are created and verified automatically through their own guest booking flows. If a bookmaker is not listing a selection, Betly falls back to a clean manual list instead of inventing a code.
                </p>
            </div>
            <div class="mt-6 flex flex-wrap gap-2">
                <a href="{{ route('builder.index') }}" class="btn-primary btn-sm"><i data-lucide="layers" class="h-3.5 w-3.5"></i> Open prediction builder</a>
                <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm">Find predictions</a>
            </div>
        </div>
    </section>

    <section class="shell py-10">
        <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($integrations as $integration)
                <div class="flex h-full flex-col rounded-xl border border-[#e2e6e0] bg-[#ffffff] p-5 shadow-card sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="font-mono text-[9px] uppercase tracking-[0.12em] text-slate-600">Bookmaker</p>
                            <h2 class="mt-2 font-display text-[28px] font-bold text-white">{{ $integration->name }}</h2>
                            <p class="font-mono text-[9px] uppercase tracking-[0.1em] text-slate-500">Betting slip transfer</p>
                        </div>
                        @if ($direct[$integration->slug] ?? false)
                            <span class="badge border-electric-400/25 bg-electric-400/10 text-electric-300 ring-electric-400/20"><i data-lucide="check-circle-2" class="h-3 w-3"></i> Direct code</span>
                        @else
                            <span class="badge border-amber-400/25 bg-amber-400/10 text-amber-300 ring-amber-400/20">Manual transfer</span>
                        @endif
                    </div>

                    <div class="mt-5 grid grid-cols-2 gap-2 text-[11px]">
                        <div class="rounded-lg border border-white/[0.06] bg-white/[0.025] p-3">
                            <p class="text-slate-500">Integration</p>
                            <p class="mt-0.5 font-semibold text-white">{{ $integration->is_enabled ? 'Enabled' : 'Disabled' }}</p>
                        </div>
                        <div class="rounded-lg border border-white/[0.06] bg-white/[0.025] p-3">
                            <p class="text-slate-500">Booking code</p>
                            <p class="mt-0.5 font-semibold {{ ($direct[$integration->slug] ?? false) ? 'text-electric-300' : 'text-amber-300' }}">{{ ($direct[$integration->slug] ?? false) ? 'Bookmaker-confirmed' : 'Created by you in-app' }}</p>
                        </div>
                    </div>

                    <p class="mt-4 text-xs leading-relaxed text-slate-400">{{ $instructions[$integration->slug] ?? 'Transfer your selections manually.' }}</p>

                    <div class="mt-auto flex flex-col gap-2 pt-5 sm:flex-row">
                        <a href="{{ route('builder.index', ['bookmaker' => $integration->slug]) }}" class="btn-primary btn-sm flex-1">Create {{ $integration->name }} slip <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></a>
                        <a href="{{ $integration->website_url }}" target="_blank" rel="noopener noreferrer" class="btn-secondary btn-sm">Open bookmaker <i data-lucide="external-link" class="h-3.5 w-3.5"></i></a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-10 grid gap-6 lg:grid-cols-[1.1fr_0.9fr]">
            <div class="surface p-6 sm:p-8">
                <p class="kicker"><i data-lucide="list-checks" class="h-3.5 w-3.5"></i> Workflow</p>
                <h2 class="mt-2 font-display text-[21px] font-bold text-white">What happens when you generate a slip</h2>
                <div class="mt-6 space-y-4">
                    @foreach ([
                        ['title' => 'Select predictions', 'text' => 'Add one market per fixture. The slip snapshots the model probability and available odds.'],
                        ['title' => 'Choose the bookmaker', 'text' => 'The same selections can be prepared for SportyBet, Bet9ja or BetKing from the builder.'],
                        ['title' => 'Bookmaker confirmation', 'text' => 'Betly submits the selections through the bookmaker\'s own booking endpoint and waits for a confirmation response.'],
                        ['title' => 'Code display or manual list', 'text' => 'A code appears only once the bookmaker confirms it. Otherwise you get a copy-ready manual transfer list.'],
                    ] as $index => $step)
                        <div class="flex gap-3">
                            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-white/10 bg-white/[0.04] font-mono text-[10px] font-bold text-electric-300">{{ $index + 1 }}</span>
                            <div>
                                <p class="text-xs font-semibold text-white">{{ $step['title'] }}</p>
                                <p class="mt-1 text-[11px] leading-relaxed text-slate-500">{{ $step['text'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="surface border-rose-400/15 bg-rose-500/[0.035] p-6 sm:p-8">
                <div class="flex items-center gap-2">
                    <i data-lucide="shield-alert" class="h-5 w-5 text-rose-300"></i>
                    <h2 class="font-display text-[18px] font-bold text-white">Our non-negotiable rule</h2>
                </div>
                <p class="mt-3 text-sm leading-relaxed text-slate-300">
                    A booking code is a bookmaker asset. Betly will never generate a random string, imitate a code, or tell you a code exists before the bookmaker has confirmed it.
                </p>
                <div class="mt-5 space-y-2.5">
                    @foreach ([
                        'We store the exact bookmaker response when a code is confirmed.',
                        'Manual transfers are clearly labelled and never look like codes.',
                        'You can copy the full selection list and use the bookmaker\'s own share feature.',
                        'Admin credentials and API keys are encrypted at rest.',
                    ] as $point)
                        <p class="flex items-start gap-2 text-[11px] leading-relaxed text-slate-400"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-electric-400"></i>{{ $point }}</p>
                    @endforeach
                </div>
                <a href="{{ route('responsible-gambling') }}" class="btn-secondary btn-sm mt-5 w-full">Responsible gambling resources</a>
            </div>
        </div>

        <div class="surface mt-10 p-6 sm:p-8">
            <p class="kicker"><i data-lucide="info" class="h-3.5 w-3.5"></i> FAQ</p>
            <h2 class="mt-2 font-display text-[21px] font-bold text-white">Booking-code questions, answered</h2>
            <div class="mt-6 grid gap-5 md:grid-cols-2">
                @foreach ($faqs as $faq)
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.025] p-4">
                        <h3 class="text-xs font-semibold text-white">{{ $faq['question'] }}</h3>
                        <p class="mt-2 text-[11px] leading-relaxed text-slate-400">{{ $faq['answer'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection
