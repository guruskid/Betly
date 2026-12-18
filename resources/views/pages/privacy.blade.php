@extends('layouts.app')

@section('title', 'Privacy & data protection — Betly')
@section('description', 'How Betly collects, uses and protects personal data under the Nigeria Data Protection Act 2023 and the guidance of the Nigeria Data Protection Commission.')

@include('partials.meta')

@section('content')
    <section class="relative border-b border-white/[0.07]">
        <div class="pointer-events-none absolute inset-0 grid-glow opacity-20"></div>
        <div class="shell relative py-14 sm:py-20">
            <div class="max-w-3xl">
                <img src="{{ asset('assets/compliance/ndpc.png') }}" alt="Nigeria Data Protection Commission" class="h-9 w-auto">
                <p class="kicker mt-5"><span class="h-px w-6 bg-electric-400/60"></span> Privacy & data protection</p>
                <h1 class="mt-3 font-display text-[40px] font-bold leading-tight tracking-tight text-white sm:text-5xl">Your data, <span class="text-electric-300">handled with care.</span></h1>
                <p class="mt-5 text-base leading-relaxed text-slate-400">
                    Betly is a football analytics service. This notice explains what personal data we collect, why we process it, and the rights you have under the Nigeria Data Protection Act 2023.
                </p>
            </div>
        </div>
    </section>

    <section class="shell py-12">
        <div class="grid gap-6 lg:grid-cols-[1.1fr_0.9fr]">
            <div class="space-y-6">
                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">What we collect</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ([
                            ['Account details', 'Your name, email address, username and a hashed password. Passwords are never stored in readable form.'],
                            ['Activity', 'Saved predictions, slips, watchlists, notification preferences, plan status and the sessions you sign in from.'],
                            ['Support messages', 'The content of requests you send to our support team.'],
                            ['Technical data', 'Device, browser and IP metadata used for security, diagnostics and keeping one active session per account.'],
                            ['Payments', 'Plan and subscription status. Card details are handled by our payment provider and are never stored by Betly.'],
                        ] as $item)
                            <div class="flex gap-3 rounded-xl border border-white/[0.06] bg-white/[0.02] p-4">
                                <i data-lucide="database" class="mt-0.5 h-4 w-4 shrink-0 text-electric-300"></i>
                                <div>
                                    <p class="text-xs font-semibold text-white">{{ $item[0] }}</p>
                                    <p class="mt-1 text-[11px] leading-relaxed text-slate-500">{{ $item[1] }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">How we use it</h2>
                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-slate-400">
                        @foreach ([
                            'Run your account and keep one active device at a time.',
                            'Sync saved picks, slips, watchlists and preferences across your account.',
                            'Deliver the notifications you ask for and nothing more.',
                            'Process subscriptions and respond to support requests.',
                            'Improve model quality using aggregated, de-identified data.',
                            'Meet our legal, accounting and security obligations.',
                        ] as $use)
                            <li class="flex gap-2.5"><i data-lucide="check" class="mt-1 h-3.5 w-3.5 shrink-0 text-electric-400"></i><span>{{ $use }}</span></li>
                        @endforeach
                    </ul>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Lawful basis</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">Under the Nigeria Data Protection Act 2023 we rely on:</p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ([
                            ['Contract', 'To provide the account and features you request.'],
                            ['Consent', 'For optional notifications and marketing. Withdraw it at any time.'],
                            ['Legitimate interests', 'Security, fraud prevention and service diagnostics.'],
                            ['Legal obligation', 'Records we are required to keep.'],
                        ] as $basis)
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-4">
                                <p class="text-xs font-bold text-electric-300">{{ $basis[0] }}</p>
                                <p class="mt-1.5 text-[11px] leading-relaxed text-slate-500">{{ $basis[1] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Sharing & retention</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We share personal data only with providers that host, secure, support or bill the service, and only under instructions that protect it. Bookmakers receive a selection only when you ask Betly to create a booking code through their own flows. We may disclose data where the law requires it. <span class="font-semibold text-slate-300">We do not sell personal data.</span>
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We keep data only for as long as it is needed for the purposes above or as long as the law requires, then delete or anonymise it. Sessions and passwords are protected with encryption in transit, hashing, scoped access and immediate session revocation when you sign out or sign in elsewhere.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Your rights</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ([
                            'Access a copy of the personal data we hold about you.',
                            'Correct information that is inaccurate or incomplete.',
                            'Request deletion of your account and associated data.',
                            'Restrict or object to certain processing.',
                            'Receive your data in a portable format.',
                            'Withdraw consent for optional notifications at any time.',
                        ] as $right)
                            <div class="flex gap-2.5 rounded-xl border border-white/[0.06] bg-white/[0.02] p-3.5">
                                <i data-lucide="shield-check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-electric-400"></i>
                                <p class="text-[11px] leading-relaxed text-slate-400">{{ $right }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-4 text-[11px] leading-relaxed text-slate-500">
                        Email <a href="mailto:{{ $supportEmail }}" class="font-semibold text-electric-300 hover:text-electric-200">{{ $supportEmail }}</a> to exercise a right. We respond within the timelines set by the NDP Act. You may also raise a concern with the Nigeria Data Protection Commission.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">Cookies, children & changes</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        The site uses only essential session and security cookies; we do not run advertising cookies. Betly is an 18+ service and is not directed at children — if we learn that a child's data was submitted, we delete it. If this notice changes, the update date below changes with it.
                    </p>
                </div>
            </div>

            <aside class="space-y-4">
                <div class="surface p-6">
                    <img src="{{ asset('assets/compliance/ndpc.png') }}" alt="Nigeria Data Protection Commission" class="h-7 w-auto">
                    <p class="mt-4 text-xs font-semibold text-white">Data protection in Nigeria</p>
                    <p class="mt-2 text-[11px] leading-relaxed text-slate-500">
                        Betly processes personal data in line with the Nigeria Data Protection Act 2023 and the guidance of the Nigeria Data Protection Commission.
                    </p>
                    <a href="https://ndpc.gov.ng" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex items-center gap-1 text-[11px] font-semibold text-electric-300 hover:text-electric-200">ndpc.gov.ng <i data-lucide="external-link" class="h-3 w-3"></i></a>
                </div>

                <div class="surface p-6">
                    <div class="flex items-center gap-2">
                        <i data-lucide="mail" class="h-4 w-4 text-sky-300"></i>
                        <p class="text-xs font-semibold text-white">Privacy contact</p>
                    </div>
                    <p class="mt-2 text-[11px] leading-relaxed text-slate-500">
                        Questions about this notice or a data request? Email
                        <a href="mailto:{{ $supportEmail }}" class="font-semibold text-slate-300 hover:text-white">{{ $supportEmail }}</a>.
                    </p>
                </div>

                <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
                    <p class="font-mono text-[9px] uppercase tracking-[0.14em] text-slate-500">Last updated</p>
                    <p class="mt-1 font-display text-[18px] font-bold text-white">11 December 2026</p>
                </div>

                <div class="surface p-6">
                    <p class="text-xs font-semibold text-white">Related</p>
                    <div class="mt-3 space-y-2">
                        <a href="{{ route('responsible-gambling') }}" class="flex items-center justify-between text-[11px] text-slate-400 hover:text-white">Responsible gambling <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                        <a href="{{ route('how-it-works') }}" class="flex items-center justify-between text-[11px] text-slate-400 hover:text-white">How our model works <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                    </div>
                </div>
            </aside>
        </div>
    </section>
@endsection
