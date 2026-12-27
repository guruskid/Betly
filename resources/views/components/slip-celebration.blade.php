@props(['slip'])

@once
    <style>
        @keyframes betlyWonIn { 0% { opacity: 0; transform: translateY(16px) scale(.96); } 100% { opacity: 1; transform: translateY(0) scale(1); } }
        @keyframes betlyWonFade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes betlyWonFloat { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-4px); } }
        .betly-won-backdrop { animation: betlyWonFade .25s ease-out both; }
        .betly-won-card { animation: betlyWonIn .45s cubic-bezier(.2,1.1,.3,1) both; }
        .betly-won-trophy { animation: betlyWonFloat 3.6s ease-in-out infinite; }
        @media (prefers-reduced-motion: reduce) {
            .betly-won-backdrop, .betly-won-card, .betly-won-trophy { animation: none !important; }
        }
    </style>
@endonce

<div class="betly-won-backdrop fixed inset-0 z-[120] flex items-center justify-center overflow-y-auto bg-ink-950/60 px-4 py-5 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="slip-celebration-title">
    <div class="betly-won-card relative my-auto max-h-[calc(100dvh-1.5rem)] w-[86vw] max-w-[320px] overflow-y-auto overscroll-contain rounded-[26px] sm:w-[33.333vw] sm:min-w-[300px] sm:max-w-[420px] bg-[#fbfcf9] text-[#1c1e19] shadow-[0_32px_90px_rgba(4,18,12,.42)] ring-1 ring-black/5">
        <form method="POST" action="{{ route('slips.celebrate', $slip->share_token) }}" class="absolute right-4 top-4 z-10">
            @csrf
            <button type="submit" class="grid h-8 w-8 place-items-center rounded-full bg-white/80 text-[#6f7367] ring-1 ring-black/5 transition hover:bg-white hover:text-[#1c1e19]" aria-label="Dismiss celebration">
                <i data-lucide="x" class="h-4 w-4"></i>
            </button>
        </form>

        <div class="relative overflow-hidden bg-[radial-gradient(circle_at_50%_-10%,rgba(31,122,77,.18),transparent_56%)] px-4 pb-4 pt-5 text-center">
            <span class="absolute left-8 top-7 h-2 w-2 rotate-12 rounded-[2px] bg-amber-400/70"></span>
            <span class="absolute right-10 top-10 h-1.5 w-3 -rotate-12 rounded-full bg-[#57b585]/70"></span>
            <span class="absolute left-14 top-28 h-1.5 w-1.5 rounded-full bg-[#1f7a4d]/50"></span>
            <span class="absolute right-9 top-28 h-2 w-2 rotate-45 rounded-[2px] bg-amber-300/80"></span>

            <div class="relative mx-auto grid h-[150px] w-[150px] place-items-center">
                <span class="absolute inset-0 rounded-full bg-[#1f7a4d]/10"></span>
                <span class="absolute inset-[12px] rounded-full bg-[#1f7a4d]/10 ring-1 ring-[#1f7a4d]/15"></span>
                <span class="absolute inset-[28px] rounded-full bg-[#1f7a4d]/10 ring-1 ring-[#1f7a4d]/15"></span>
                <span class="betly-won-trophy relative grid h-[100px] w-[100px] place-items-center rounded-full bg-gradient-to-b from-[#237f54] to-[#15553a] shadow-[0_16px_34px_rgba(31,122,77,.34)] ring-4 ring-white">
                    <svg viewBox="0 0 48 48" fill="none" aria-hidden="true" class="h-14 w-14 text-amber-200">
                        <path d="M15 8h18v7c0 7.2-3.7 12-9 12s-9-4.8-9-12V8Z" fill="currentColor"/>
                        <path d="M15 11H9.5v3.5c0 4.3 2.4 7 6.4 7.5M33 11h5.5v3.5c0 4.3-2.4 7-6.4 7.5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
                        <path d="M24 27v6m-7 7h14m-11 0c0-4 1.7-7 4-7s4 3 4 7" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
            </div>

            <div class="mt-0 inline-flex items-center gap-1.5 rounded-full bg-[#edf4ee] px-3 py-1 text-[9px] font-bold uppercase tracking-[0.16em] text-[#1d7047] ring-1 ring-[#1f7a4d]/10">
                <i data-lucide="check-circle-2" class="h-3 w-3"></i>
                Winning slip
            </div>
            <h2 id="slip-celebration-title" class="mt-2 font-display text-[27px] font-extrabold tracking-[-0.03em] text-[#1c1e19]">Slip won!</h2>
            <p class="mx-auto mt-1 max-w-[250px] text-[12px] leading-relaxed text-[#6f7367]">
                Every selection on your {{ $slip->bookmaker?->name ?? 'bookmaker' }} slip landed.
            </p>
        </div>

        <div class="px-4 pb-4">
            @if ($slip->selections->isNotEmpty())
                <div class="overflow-hidden rounded-2xl border border-[#e3e9e2] bg-white">
                    @foreach ($slip->selections->take(2) as $selection)
                        <div class="flex items-center gap-3 px-4 py-3 {{ ! $loop->last ? 'border-b border-[#eef2ed]' : '' }}">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#edf4ee] text-[#1d7047]">
                                <i data-lucide="check" class="h-3.5 w-3.5"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[11.5px] font-semibold text-[#1c1e19]">{{ $selection->home_team_name }} vs {{ $selection->away_team_name }}</p>
                                <p class="truncate text-[10px] text-[#6f7367]">{{ $selection->outcome_label }}</p>
                            </div>
                            @if ($selection->odds)
                                <span class="font-mono text-[10px] font-semibold text-[#6f7367]">{{ number_format((float) $selection->odds, 2) }}</span>
                            @endif
                        </div>
                    @endforeach
                    @if ($slip->selections->count() > 2)
                        <p class="border-t border-[#eef2ed] bg-[#f8faf7] px-4 py-2 text-center text-[9px] font-semibold uppercase tracking-[0.1em] text-[#6f7367]">+{{ $slip->selections->count() - 2 }} more winning legs</p>
                    @endif
                </div>
            @endif

            <div class="mt-3 grid grid-cols-2 gap-2.5">
                <div class="rounded-2xl border border-[#e3e9e2] bg-white px-4 py-3">
                    <p class="text-[8px] font-bold uppercase tracking-[0.14em] text-[#85897d]">Total odds</p>
                    <p class="mt-1 font-mono text-lg font-bold text-[#1c1e19]">{{ $slip->total_odds ? number_format((float) $slip->total_odds, 2) : '—' }}</p>
                </div>
                <div class="rounded-2xl border border-[#e3e9e2] bg-white px-4 py-3">
                    <p class="text-[8px] font-bold uppercase tracking-[0.14em] text-[#85897d]">Legs won</p>
                    <p class="mt-1 font-mono text-lg font-bold text-[#1d7047]">{{ $slip->selections_count }}/{{ $slip->selections_count }}</p>
                </div>
            </div>

            <div class="mt-4 flex flex-col gap-2">
                <a href="{{ route('slips.show', $slip->share_token) }}" class="btn-primary h-11 w-full justify-center rounded-xl">
                    <i data-lucide="trophy" class="h-4 w-4"></i>
                    View winning slip
                </a>
                <form method="POST" action="{{ route('slips.celebrate', $slip->share_token) }}" class="w-full">
                    @csrf
                    <button type="submit" class="inline-flex h-10 w-full items-center justify-center rounded-xl border border-[#d9ded7] bg-white px-4 text-xs font-semibold text-[#464a40] transition hover:border-[#1f7a4d]/30 hover:bg-[#f7faf7]">
                        Nice, keep it
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
