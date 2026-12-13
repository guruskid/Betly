@extends('layouts.app')

@section('title', 'Terms of Service — Betly')
@section('description', 'The agreement that governs your use of Betly: eligibility, plans and billing, fair use, predictions and booking codes, liability and termination.')

@section('content')
    <section class="relative border-b border-white/[0.07]">
        <div class="pointer-events-none absolute inset-0 grid-glow opacity-20"></div>
        <div class="shell relative py-14 sm:py-20">
            <div class="max-w-3xl">
                <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Legal</p>
                <h1 class="mt-3 font-display text-[40px] font-bold leading-tight tracking-tight text-white sm:text-5xl">Terms of <span class="text-electric-300">Service.</span></h1>
                <p class="mt-5 text-base leading-relaxed text-slate-400">
                    These terms form the agreement between you and Betly for the use of our website, mobile apps and prediction tools. Please read them before you create an account or pay for a plan.
                </p>
                <p class="mt-3 font-mono text-[10px] uppercase tracking-[0.12em] text-slate-500">Last updated 13 December 2026</p>
            </div>
        </div>
    </section>

    <section class="shell py-12">
        <div class="grid gap-6 lg:grid-cols-[1.15fr_0.85fr]">
            <div class="space-y-6">
                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">1. Agreement and eligibility</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        By using Betly you accept these terms. If you do not accept them, do not use the service. You must be at least 18 years old and legally able to enter into a contract where you live. You are responsible for making sure that using a football analytics service is lawful for you in your jurisdiction.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We may update these terms as the product changes. When we do, we publish the new version on this page and update the date above. Continuing to use Betly after a change means you accept the updated terms.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">2. What Betly is — and is not</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Betly is a football analytics service. We publish statistical probabilities, fair-odds estimates and model commentary for football fixtures, and we help you turn selections into booking codes with licensed bookmakers.
                    </p>
                    <div class="mt-4 rounded-xl border border-rose-400/25 bg-rose-400/[0.04] p-4">
                        <p class="text-xs font-semibold text-rose-200">Betly is not a bookmaker.</p>
                        <p class="mt-1.5 text-[11px] leading-relaxed text-slate-400">
                            We do not accept stakes, hold customer funds, take a share of winnings or process bets. Any bet you place is between you and your chosen bookmaker, under that bookmaker's own terms, and you place it at your own risk.
                        </p>
                    </div>
                    <p class="mt-4 text-sm leading-relaxed text-slate-400">
                        Probabilities are estimates produced by a statistical model. They are not guarantees, tips, financial advice or a promise of any result. A high-probability selection can still lose, and past model performance does not predict future outcomes.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">3. Your account</h2>
                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-slate-400">
                        @foreach ([
                            'Give accurate registration details and keep your password private.',
                            'One person per account. Do not share credentials or resell access.',
                            'We keep one active session per account; signing in elsewhere ends the previous session.',
                            'Tell us promptly if you believe your account has been compromised.',
                            'You are responsible for activity carried out through your account.',
                        ] as $rule)
                            <li class="flex gap-2.5"><i data-lucide="check" class="mt-1 h-3.5 w-3.5 shrink-0 text-electric-400"></i><span>{{ $rule }}</span></li>
                        @endforeach
                    </ul>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">4. Plans, billing and renewals</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-3">
                        @foreach ([
                            ['Free', '₦0', 'Three markets, three builder selections'],
                            ['Pro Weekly', '₦5,000', 'All markets, 20 builder selections'],
                            ['Pro Monthly', '₦15,000', 'All markets, 20 builder selections'],
                            ['Pro Yearly', '₦120,000', 'All markets, 20 builder selections'],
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
                            'Prices are shown in Nigerian naira and include any applicable taxes unless stated otherwise.',
                            'Pro plans renew automatically for the same period through our payment provider until you turn auto-renew off.',
                            'Turning auto-renew off keeps your access until the end of the period you have already paid for. It does not refund that period.',
                            'Switching between paid plans takes effect immediately. We do not prorate or refund the unused part of the previous plan.',
                            'A failed renewal may suspend Pro access until payment succeeds.',
                            'We may change prices or plan features. Existing paid periods are honoured, and new prices apply from your next renewal.',
                        ] as $billing)
                            <li class="flex gap-2.5"><i data-lucide="check" class="mt-1 h-3.5 w-3.5 shrink-0 text-electric-400"></i><span>{{ $billing }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-[11px] leading-relaxed text-slate-500">
                        Payments are handled by our payment partners. Card details are entered on their secure pages and are never stored by Betly. Contact <a href="mailto:{{ $supportEmail }}" class="font-semibold text-electric-300 hover:text-electric-200">{{ $supportEmail }}</a> for billing questions.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">5. Fair use</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">You agree not to:</p>
                    <ul class="mt-4 space-y-2.5 text-sm leading-relaxed text-slate-400">
                        @foreach ([
                            'Scrape, crawl or bulk-extract predictions, odds or any other content.',
                            'Resell, redistribute or republish Betly data or model output without written permission.',
                            'Circumvent plan limits, market locks, trials or access controls.',
                            'Interfere with the service, probe it for vulnerabilities, or place unreasonable load on it.',
                            'Use the service to break any law, including advertising or facilitating unlicensed gambling.',
                        ] as $limit)
                            <li class="flex gap-2.5"><i data-lucide="x" class="mt-1 h-3.5 w-3.5 shrink-0 text-rose-300"></i><span>{{ $limit }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-[11px] leading-relaxed text-slate-500">
                        We may rate-limit, suspend or close accounts that breach these rules.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">6. Predictions, booking codes and third parties</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Fixture, team, odds and result data come from third-party providers, and booking codes are created on bookmaker platforms. We work to keep this information accurate and current, but we cannot guarantee that it is complete, uninterrupted or free of error.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        A booking code is only a transfer of selections to a bookmaker. It is not a bet until you place it, and the bookmaker may change, restrict or void markets under its own rules. Always check the code and its terms on the bookmaker's site before staking money.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Some links lead to third-party sites. We are not responsible for their content, availability or practices.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">7. Intellectual property</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        The Betly name, interface, model, written analysis and design are owned by Betly or its licensors. We grant you a personal, non-exclusive, non-transferable right to use the service for your own non-commercial purposes during your plan. All other rights are reserved.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Club and bookmaker names, crests and logos belong to their respective owners and are used for identification only.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">8. Availability and changes</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We aim to keep Betly available, but maintenance, provider outages, network failures and events outside our control can interrupt it. We may add, change or remove features, and we may suspend the service for repair or legal reasons. Where a paid feature is unavailable for a prolonged period because of a fault on our side, contact support and we will review your case.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">9. Limitation of liability</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        To the fullest extent allowed by law, Betly is not liable for indirect or consequential loss, lost profits, lost opportunity, or any loss arising from a betting decision you make. Our total liability for any claim relating to the service is limited to the amount you paid us in the three months before the claim arose.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Nothing in these terms excludes liability that cannot lawfully be excluded, including liability for fraud or for death or personal injury caused by negligence.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">10. Termination and account deletion</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        You can stop using Betly at any time and request deletion of your account. Deleting your account ends access, including any remaining paid period, and removes personal data except records we must keep for accounting, security or legal reasons. You can also delete your account from the mobile app under Account → Delete account.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        We may suspend or close an account that breaches these terms, presents a security risk, or is used unlawfully. Where reasonable, we will tell you why.
                    </p>
                </div>

                <div class="surface p-6 sm:p-8">
                    <h2 class="font-display text-[25px] font-bold text-white">11. Governing law and contact</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        These terms are governed by the laws of the Federal Republic of Nigeria. Disputes will first be raised with our support team in good faith, and then with the courts of Nigeria unless the law where you live gives you mandatory consumer rights.
                    </p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-400">
                        Questions about these terms: <a href="mailto:{{ $supportEmail }}" class="font-semibold text-electric-300 hover:text-electric-200">{{ $supportEmail }}</a>. For responsible-play resources, see our
                        <a href="{{ route('responsible-gambling') }}" class="font-semibold text-electric-300 hover:text-electric-200">safer play page</a>.
                    </p>
                </div>
            </div>

            <aside class="space-y-4">
                <div class="surface p-5">
                    <p class="font-mono text-[9px] uppercase tracking-[0.14em] text-slate-500">On this page</p>
                    <ul class="mt-3 space-y-2 text-[11px] text-slate-400">
                        @foreach ([
                            'Agreement and eligibility',
                            'What Betly is — and is not',
                            'Your account',
                            'Plans, billing and renewals',
                            'Fair use',
                            'Predictions, codes and third parties',
                            'Intellectual property',
                            'Availability and changes',
                            'Limitation of liability',
                            'Termination and deletion',
                            'Governing law and contact',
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
