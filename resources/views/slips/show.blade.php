@extends('layouts.app')

@section('title', 'Betting slip #'.$slip->id.' — Betly')

@include('partials.meta', [
    'canonicalUrl' => route('slips.show', $slip),
    'robots' => 'noindex, follow',
])

@php
    $bookmaker = $slip->bookmaker;
    $isConfirmed = $slip->hasConfirmedCode();
    $manual = $slip->code_status === \App\Enums\BookingCodeStatus::Manual || $slip->code_status === \App\Enums\BookingCodeStatus::Unavailable;
    $failed = $slip->code_status === \App\Enums\BookingCodeStatus::Failed;
    $instructions = $slip->meta['manual_instructions'] ?? null;
    $hasSampleLegs = $slip->selections->contains(fn ($selection): bool => $selection->fixture?->isSample() ?? false);
    $bookmakerManager = app(\App\Services\Bookmakers\BookmakerManager::class);
    $driver = $bookmaker !== null ? $bookmakerManager->driver($bookmaker) : null;
    $directSupported = $driver !== null && $driver->supportsDirectBooking($bookmaker);
    $listingWindowDays = \App\Services\Bookmakers\BettingSlipService::BOOKMAKER_LISTING_WINDOW_DAYS;
    $futureSelections = $slip->selections
        ->filter(fn ($selection): bool => $selection->kickoff_at !== null
            && $selection->kickoff_at->gt(now()->addDays($listingWindowDays)))
        ->values();
    $hasFutureSelections = $futureSelections->isNotEmpty();
    $manualStatus = $slip->code_status === \App\Enums\BookingCodeStatus::Manual;
    $slipDirect = $directSupported && $driver !== null && $driver->supportsSlip($slip) && ! $hasFutureSelections && ! $manualStatus;
    $supportedMarketCodes = $bookmaker !== null
        ? $bookmakerManager->supportedMarketCodes($bookmaker)
        : [];
    $unsupportedMarketNames = $slip->selections
        ->filter(fn ($selection): bool => ! in_array(
            $selection->prediction?->market?->code,
            $supportedMarketCodes,
            true,
        ))
        ->map(fn ($selection): string => (string) ($selection->market_name ?: $selection->prediction?->market?->name))
        ->filter()
        ->unique()
        ->values();
    $manualFinal = $directSupported
        && $manualStatus
        && ! $hasFutureSelections
        && ! $hasSampleLegs;
    $manualOnlyMarket = $manualFinal && $unsupportedMarketNames->isNotEmpty();
    $directBookmakers = collect($bookmakerOptions ?? [])
        ->where('direct', true)
        ->values();
    $alternativeDirectBookmakers = $directBookmakers
        ->where('current', false)
        ->values();
    $premium = app(\App\Services\Billing\PlanAccessService::class)->hasPremium($slip->user);
    $manualInstructions = $instructions ?? 'Copy the selections below into the '.($bookmaker?->name ?? 'bookmaker').' app, enter your own stake and place the slip.';
@endphp

@section('content')
    <div class="shell py-8 sm:py-10">
        <nav class="flex items-center gap-2 text-[11px] text-slate-500">
            <a href="{{ route('home') }}" class="hover:text-slate-300">Home</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <a href="{{ route('builder.index') }}" class="hover:text-slate-300">Prediction builder</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <span class="text-slate-300">Slip #{{ $slip->id }}</span>
        </nav>

        <div class="mt-4 grid gap-6 lg:grid-cols-[1.35fr_0.85fr] lg:items-start">
            <div class="space-y-5">
                <div class="surface relative overflow-hidden">
                    <div class="pointer-events-none absolute inset-0 grid-glow opacity-20"></div>
                    <div class="relative p-5 sm:p-7">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                @if ($bookmaker?->logo_url)
                                    <img src="{{ $bookmaker->logo_url }}" alt="{{ $bookmaker->name }}" class="h-9 w-auto">
                                @else
                                    <span class="grid h-12 w-12 place-items-center rounded-xl bg-white/[0.04] text-slate-300"><i data-lucide="wallet" class="h-5 w-5"></i></span>
                                @endif
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-500">Betting slip</p>
                                    <h1 class="font-display text-[21px] font-bold text-white">{{ $bookmaker?->name ?? 'Bookmaker' }}</h1>
                                    <p class="text-[11px] text-slate-500">{{ $slip->selections_count }} {{ Str::plural('selection', $slip->selections_count) }} · created {{ $slip->created_at->format('d M Y, H:i') }}</p>
                                </div>
                            </div>
                            <div class="flex flex-col items-end gap-2">
                                <span class="badge {{ $slip->status->badgeClasses() }}">{{ $slip->status->label() }}</span>
                                <span class="text-[10px] text-slate-500">Slip #{{ $slip->id }}</span>
                            </div>
                        </div>

                        <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-3">
                                <p class="text-[9px] uppercase tracking-wider text-slate-500">Selections</p>
                                <p class="mt-1 font-display text-[18px] font-bold text-white">{{ $slip->selections_count }}</p>
                            </div>
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-3">
                                <p class="text-[9px] uppercase tracking-wider text-slate-500">Total odds</p>
                                <p class="mt-1 font-display text-[18px] font-bold text-white">{{ $slip->total_odds ? number_format((float) $slip->total_odds, 2) : '—' }}</p>
                            </div>
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-3">
                                <p class="text-[9px] uppercase tracking-wider text-slate-500">Code status</p>
                                <p class="mt-1 text-xs font-semibold {{ $isConfirmed ? 'text-electric-300' : ($failed ? 'text-rose-300' : 'text-amber-300') }}">{{ $slip->code_status->label() }}</p>
                            </div>
                            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-3">
                                <p class="text-[9px] uppercase tracking-wider text-slate-500">Generated</p>
                                <p class="mt-1 text-xs font-semibold text-white">{{ $slip->code_generated_at?->format('d M, H:i') ?? 'Not yet' }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Booking code card --}}
                <div class="surface overflow-hidden">
                    @if ($isConfirmed)
                        <div class="bg-gradient-to-br from-electric-500/[0.14] to-transparent p-5 sm:p-7">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2 text-electric-300">
                                    <i data-lucide="shield-check" class="h-4 w-4"></i>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em]">Bookmaker-confirmed code</p>
                                </div>
                                <span class="badge border-electric-400/25 bg-electric-400/10 text-electric-300 ring-electric-400/20">Verified</span>
                            </div>
                            <p class="mt-4 text-[11px] text-slate-400">Use this code inside {{ $bookmaker->name }} to load the selections.</p>
                            <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">
                                <div class="flex-1 rounded-xl border border-electric-400/25 bg-ink-950/70 px-4 py-3.5 text-center sm:text-left">
                                    <p class="font-mono text-2xl font-bold tracking-[0.2em] text-white">{{ $slip->code }}</p>
                                </div>
                                <button type="button" x-data="copyButton(@js($slip->code))" @click="copy()" class="btn-primary btn-sm">
                                    <i data-lucide="copy" class="h-3.5 w-3.5"></i> <span x-text="copied ? 'Copied' : 'Copy code'">Copy code</span>
                                </button>
                                <a href="{{ $bookmaker->betting_url ?? $bookmaker->website_url }}" target="_blank" rel="noopener noreferrer" class="btn-secondary btn-sm">Open {{ $bookmaker->name }} <i data-lucide="external-link" class="h-3.5 w-3.5"></i></a>
                            </div>
                            <p class="mt-3 text-[9px] text-slate-600">Generated {{ $slip->code_generated_at?->format('d M Y, H:i') }} · Code confirmed by the bookmaker API. Always verify the selections before staking.</p>
                        </div>
                    @else
                        <div class="p-5 sm:p-7">
                            <div class="flex items-start gap-3">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border {{ $failed ? 'border-rose-400/25 bg-rose-500/10 text-rose-300' : 'border-amber-400/25 bg-amber-400/10 text-amber-300' }}">
                                    <i data-lucide="{{ $failed ? 'x-circle' : 'triangle-alert' }}" class="h-5 w-5"></i>
                                </span>
                                <div>
                                    <h2 class="font-display text-[18px] font-bold text-white">
                                        @if ($hasSampleLegs)
                                            These matches cannot be booked
                                        @elseif ($failed)
                                            Code generation failed
                                        @elseif ($slipDirect)
                                            Ready to generate your {{ $bookmaker?->name }} code
                                        @elseif ($hasFutureSelections)
                                            These matches are not listed yet
                                        @elseif ($manual)
                                            Manual transfer list ready
                                        @else
                                            Manual transfer list required
                                        @endif
                                    </h2>
                                    <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                                        @if ($hasSampleLegs)
                                            This slip was built from Betly's sample dataset, which no real bookmaker lists.
                                        @elseif ($failed)
                                            {{ $slip->meta['booking_message'] ?? 'The bookmaker API did not return a confirmed code. Nothing was fabricated.' }}
                                        @elseif ($slipDirect)
                                            {{ $bookmaker?->name }} creates the code for this slip. It is shown only after {{ $bookmaker?->name }} confirms it.
                                        @elseif ($hasFutureSelections)
                                            {{ $bookmaker?->name }} has not listed these matches yet because they are more than {{ $listingWindowDays }} days away:
                                            {{ $futureSelections->map(fn ($selection) => $selection->home_team_name.' vs '.$selection->away_team_name.' ('.$selection->kickoff_at->format('j M Y').')')->implode(', ') }}.
                                            Bookmakers open these markets closer to kick-off. Use the copy-ready manual transfer list below, and try generating a code again nearer match day.
                                        @elseif ($manualOnlyMarket)
                                            {{ $bookmaker?->name }} does not offer a direct booking code for: {{ $unsupportedMarketNames->implode(', ') }}. This slip is saved as a copy-ready manual transfer list — no direct code exists for this market and no code was fabricated.
                                        @elseif (! empty($slip->meta['booking_message']))
                                            {{ $slip->meta['booking_message'] }}
                                        @else
                                            One or more selections are not listed for a direct {{ $bookmaker?->name }} code. Use the copy-ready manual transfer list below and create a real code inside the bookmaker app.
                                        @endif
                                    </p>
                                </div>
                            </div>

                            @if (! empty($slip->meta['code_deleted_at']))
                                <div class="mt-4 rounded-xl border border-white/[0.08] bg-white/[0.025] p-4">
                                    <div class="flex items-center gap-2">
                                        <i data-lucide="clock-3" class="h-4 w-4 text-slate-400"></i>
                                        <p class="text-[11px] font-semibold text-slate-300">Booking code removed</p>
                                    </div>
                                    <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">
                                        The first match on this slip has kicked off, so the booking code is no longer valid and has been deleted.
                                    </p>
                                </div>
                            @endif

                            @if ($hasSampleLegs)
                                <div class="mt-4 rounded-xl border border-amber-400/25 bg-amber-400/[0.06] p-4">
                                    <p class="text-[11px] font-semibold text-amber-200">This slip uses sample fixtures</p>
                                    <p class="mt-1 text-[10px] leading-relaxed text-amber-100/70">
                                        These matches come from Betly's bundled demo dataset, not a bookmaker feed, so no booking code can exist for them.
                                        Build a slip from real fixtures (for example today's Premier League or Serie A games) to generate a BetKing code.
                                    </p>
                                </div>
                            @elseif (! $premium)
                                <div class="mt-4 rounded-xl border border-amber-400/25 bg-amber-400/[0.06] p-4">
                                    <div class="flex items-center gap-2">
                                        <i data-lucide="lock" class="h-4 w-4 text-amber-300"></i>
                                        <p class="text-[11px] font-semibold text-amber-200">Bookmaker codes are a Pro feature</p>
                                    </div>
                                    <p class="mt-1.5 text-[10px] leading-relaxed text-amber-100/70">
                                        Your current plan can keep building slips and copying selections manually. Upgrade to Pro to let Betly request a confirmed code automatically.
                                    </p>
                                    <a href="{{ route('pricing') }}" class="btn-primary btn-sm mt-3">Upgrade to Pro</a>
                                </div>
                                <div class="mt-4 rounded-xl border border-white/[0.07] bg-white/[0.025] p-4">
                                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">How to transfer manually</p>
                                    <p class="mt-2 text-xs leading-relaxed text-slate-300">{{ $manualInstructions }}</p>
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <button type="button" x-data="copyButton(@js($selectionText))" @click="copy()" class="btn-secondary btn-sm"><i data-lucide="copy" class="h-3.5 w-3.5"></i> <span x-text="copied ? 'Copied' : 'Copy selections'">Copy selections</span></button>
                                        <a href="{{ route('slips.selections', $slip->share_token) }}" class="btn-ghost btn-sm"><i data-lucide="download" class="h-3.5 w-3.5"></i> Download list</a>
                                        <a href="{{ $bookmaker->betting_url ?? $bookmaker->website_url }}" target="_blank" rel="noopener noreferrer" class="btn-ghost btn-sm">Open {{ $bookmaker->name }} <i data-lucide="external-link" class="h-3.5 w-3.5"></i></a>
                                    </div>
                                </div>
                            @else
                                @if ($instructions || ! $slipDirect)
                                    <div class="mt-4 rounded-xl border border-white/[0.07] bg-white/[0.025] p-4">
                                        <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">How to transfer manually</p>
                                        <p class="mt-2 text-xs leading-relaxed text-slate-300">{{ $instructions ?? $manualInstructions }}</p>
                                        <div class="mt-3 flex flex-wrap gap-2">
                                            <button type="button" x-data="copyButton(@js($selectionText))" @click="copy()" class="btn-secondary btn-sm"><i data-lucide="copy" class="h-3.5 w-3.5"></i> <span x-text="copied ? 'Copied' : 'Copy selections'">Copy selections</span></button>
                                            <a href="{{ route('slips.selections', $slip->share_token) }}" class="btn-ghost btn-sm"><i data-lucide="download" class="h-3.5 w-3.5"></i> Download list</a>
                                            <a href="{{ $bookmaker->betting_url ?? $bookmaker->website_url }}" target="_blank" rel="noopener noreferrer" class="btn-ghost btn-sm">Open {{ $bookmaker->name }} <i data-lucide="external-link" class="h-3.5 w-3.5"></i></a>
                                        </div>
                                    </div>
                                @endif
                                @if (! $manualFinal)
                                    <form method="POST" action="{{ route('slips.generate', $slip->share_token) }}" data-ajax="true" class="mt-4">
                                        @csrf
                                        <button type="submit" class="btn-primary w-full" onclick="window.setButtonLoading(this)">
                                            <i data-lucide="wand-2" class="h-4 w-4"></i>
                                            @if ($slipDirect)
                                                Generate {{ $bookmaker?->name }} Code
                                            @else
                                                Prepare {{ $bookmaker?->name }} Manual Transfer
                                            @endif
                                        </button>
                                        <p class="mt-2 text-center text-[9px] text-slate-600">
                                            @if ($slipDirect)
                                                This can take up to 30 seconds while {{ $bookmaker?->name }} checks its live fixture list. It is shown only after {{ $bookmaker?->name }} confirms it.
                                            @else
                                                This slip uses a market the bookmaker does not list directly. This action confirms the manual fallback — no fake code is returned.
                                            @endif
                                        </p>
                                    </form>
                                @endif
                            @endif
                        </div>
                    @endif
                </div>

                @if ($alternativeDirectBookmakers->isNotEmpty())
                    <div class="surface p-5">
                        <div class="flex items-center gap-2">
                            <i data-lucide="repeat-2" class="h-4 w-4 text-electric-300"></i>
                            <h2 class="font-display text-[16px] font-bold text-white">Change bookmaker</h2>
                        </div>
                        <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">
                            Switch this slip to a bookmaker that can generate a real code for every selection. Manual-only options are hidden.
                        </p>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            @foreach ($directBookmakers as $option)
                                @if ($option['current'])
                                    <div class="flex items-center gap-3 rounded-xl border border-electric-400/35 bg-electric-400/[0.08] p-3">
                                        <span class="grid h-8 min-w-8 place-items-center rounded-lg bg-electric-400/15 text-[9px] font-bold text-electric-300"><i data-lucide="check" class="h-3.5 w-3.5"></i></span>
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-semibold text-white">{{ $option['name'] }}</p>
                                            <p class="text-[9px] text-electric-200/80">Current · direct code available</p>
                                        </div>
                                    </div>
                                @else
                                    <form method="POST" action="{{ route('slips.bookmaker', $slip->share_token) }}">
                                        @csrf
                                        <input type="hidden" name="bookmaker" value="{{ $option['slug'] }}">
                                        <button type="submit" class="flex w-full items-center gap-3 rounded-xl border border-white/10 bg-white/[0.02] p-3 text-left transition hover:border-electric-400/30 hover:bg-electric-400/[0.04]">
                                            @if (! empty($option['logo_url']))
                                                <img src="{{ $option['logo_url'] }}" alt="{{ $option['name'] }}" class="h-6 w-auto">
                                            @else
                                                <span class="text-[11px] font-semibold text-white">{{ $option['name'] }}</span>
                                            @endif
                                            <div class="ml-auto text-right">
                                                <p class="text-[11px] font-semibold text-white">Switch to {{ $option['name'] }}</p>
                                                <p class="text-[9px] text-electric-200/70">Real code, verified automatically</p>
                                            </div>
                                            <i data-lucide="arrow-right" class="h-3.5 w-3.5 shrink-0 text-slate-500"></i>
                                        </button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Selections --}}
                <div class="surface overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-white/[0.07] p-5">
                        <div>
                            <h2 class="font-display text-[18px] font-bold text-white">Selections</h2>
                            <p class="mt-1 text-[11px] text-slate-500">One market per match. Model probabilities do not change once the slip is created.</p>
                        </div>
                        <span class="badge border-white/10 bg-white/[0.04] text-slate-400 ring-white/10">{{ $slip->selections->count() }} {{ Str::plural('pick', $slip->selections->count()) }}</span>
                    </div>
                    <div class="divide-y divide-white/[0.05]">
                        @foreach ($slip->selections as $selection)
                            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:gap-4 sm:p-5">
                                <div class="flex min-w-0 flex-1 items-center gap-3">
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-white/[0.04] font-mono text-[10px] text-slate-500">{{ $loop->iteration }}</span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-white">{{ $selection->home_team_name }} <span class="text-slate-500">vs</span> {{ $selection->away_team_name }}</p>
                                        <p class="mt-0.5 text-[10px] text-slate-500">{{ $selection->league_name }} · {{ $selection->kickoff_at?->format('D j M, H:i') }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-4 pl-10 sm:pl-0">
                                    <div class="text-right">
                                        <p class="text-xs font-medium text-white">{{ $selection->outcome_label }}</p>
                                        <p class="text-[10px] text-slate-500">{{ $selection->market_name }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-mono text-sm font-bold text-electric-300">{{ number_format((float) $selection->probability, 1) }}%</p>
                                        <p class="text-[9px] text-slate-600">{{ $selection->odds ? 'odds '.number_format((float) $selection->odds, 2) : 'no odds' }}</p>
                                    </div>
                                    @unless ($isConfirmed)
                                        <form method="POST" action="{{ route('slips.remove-selection', [$slip->share_token, $selection->id]) }}" data-ajax="true">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="grid h-8 w-8 place-items-center rounded-lg border border-white/10 text-slate-500 transition hover:border-rose-400/30 hover:text-rose-300" title="Remove selection" aria-label="Remove {{ $selection->home_team_name }} vs {{ $selection->away_team_name }}">
                                                <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    @endunless
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <aside class="space-y-4">
                <div class="surface p-5">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400">Private slip</p>
                    <p class="mt-2 text-[10px] leading-relaxed text-slate-500">Only the account that created this slip can open it. It is not visible to other users.</p>
                    <div class="mt-3 flex items-center gap-2 rounded-lg border border-[#e8ece7] bg-[#fbfcfa] px-3 py-2">
                        <div class="min-w-0 flex-1">
                            <p class="text-[8px] font-bold uppercase tracking-[0.08em] text-slate-500">Betly code</p>
                            <p class="font-mono text-sm font-bold tracking-[0.08em] text-[#1d7047]">BETLY-{{ $slip->id }}</p>
                        </div>
                        <button type="button" x-data="copyButton(@js('BETLY-'.$slip->id))" @click="copy()" class="btn-secondary btn-sm shrink-0"><i data-lucide="copy" class="h-3.5 w-3.5"></i> <span x-text="copied ? 'Copied' : 'Copy'">Copy</span></button>
                    </div>
                    <p class="mt-1.5 text-[9px] leading-relaxed text-slate-500">Use this code in the analyzer to score every leg automatically.</p>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <a href="{{ route('builder.index') }}" class="btn-secondary btn-sm">New slip</a>
                        <a href="{{ route('predictions.index') }}" class="btn-ghost btn-sm">Add picks</a>
                    </div>
                </div>

                <div class="surface p-5">
                    <div class="flex items-center gap-2">
                        <i data-lucide="shield-alert" class="h-4 w-4 text-amber-300"></i>
                        <p class="text-xs font-semibold text-white">Honesty guarantee</p>
                    </div>
                    <p class="mt-2 text-[11px] leading-relaxed text-slate-400">
                        Betly never invents a booking code. A code is shown only when the bookmaker's own system confirms it. If direct access is unavailable, the slip becomes a manual transfer list.
                    </p>
                    <a href="{{ route('bookmakers.index') }}" class="mt-3 inline-flex items-center gap-1 text-[11px] font-semibold text-electric-300 hover:text-electric-200">How bookmaker codes work <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                </div>

                <div class="rounded-2xl border border-rose-400/15 bg-rose-500/[0.04] p-5">
                    <div class="flex items-center gap-2">
                        <span class="grid h-6 min-w-6 place-items-center rounded-md border border-rose-400/30 bg-rose-500/10 text-[9px] font-bold text-rose-300">18+</span>
                        <p class="text-xs font-semibold text-rose-200">Before you stake</p>
                    </div>
                    <p class="mt-2 text-[11px] leading-relaxed text-slate-400">{{ $responsibleNotice }}</p>
                </div>
            </aside>
        </div>
    </div>
@endsection
