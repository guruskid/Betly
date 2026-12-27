@props(['slip'])

@once
    <style>
        @keyframes betlyCelebrateIn { 0% { opacity: 0; transform: scale(.86) translateY(22px); } 100% { opacity: 1; transform: scale(1) translateY(0); } }
        @keyframes betlyFadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes betlyTrophyFloat { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-5px); } }
        @keyframes betlyHalo { 0%, 100% { opacity: .55; transform: scale(1); } 50% { opacity: .9; transform: scale(1.06); } }
        @keyframes betlySparkle { 0%, 100% { opacity: .25; transform: scale(.8); } 50% { opacity: 1; transform: scale(1.15); } }
        @keyframes betlyRibbon { 0% { transform: translateY(-30px) rotate(0deg); opacity: 0; } 14% { opacity: 1; } 100% { transform: translateY(420px) rotate(320deg); opacity: 0; } }
        .betly-celebration-backdrop { animation: betlyFadeIn .28s ease-out both; }
        .betly-celebration-card { animation: betlyCelebrateIn .55s cubic-bezier(.2,1.15,.3,1) both; }
        .betly-trophy-float { animation: betlyTrophyFloat 3s ease-in-out infinite; }
        .betly-trophy-halo { animation: betlyHalo 3.2s ease-in-out infinite; }
        .betly-sparkle { animation: betlySparkle 1.8s ease-in-out infinite; }
        .betly-ribbon { position: absolute; top: -24px; width: 7px; height: 18px; border-radius: 999px; animation: betlyRibbon 2.8s linear infinite; }
        @media (prefers-reduced-motion: reduce) {
            .betly-celebration-backdrop, .betly-celebration-card, .betly-trophy-float, .betly-trophy-halo, .betly-sparkle, .betly-ribbon { animation: none !important; }
        }
    </style>
@endonce

<div class="betly-celebration-backdrop fixed inset-0 z-[120] flex items-center justify-center bg-ink-950/85 px-4 py-6 backdrop-blur-md" role="dialog" aria-modal="true" aria-labelledby="slip-celebration-title">
    <div class="betly-celebration-card relative w-full max-w-lg overflow-hidden rounded-[30px] border border-amber-200/25 bg-[#0b1712] shadow-[0_30px_90px_rgba(0,0,0,.55),0_0_0_1px_rgba(255,255,255,.04)]">
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_50%_0%,rgba(245,196,81,.18),transparent_48%),radial-gradient(circle_at_15%_100%,rgba(87,181,133,.16),transparent_42%)]"></div>
        <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-amber-200/60 to-transparent"></div>

        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            @foreach ([['6%', '#f5c451', '0s', 1.1], ['14%', '#57b585', '.4s', .8], ['24%', '#f5c451', '.9s', 1.3], ['33%', '#f08a7c', '.2s', .9], ['44%', '#f5c451', '1.3s', 1.2], ['55%', '#57b585', '.7s', .8], ['66%', '#8cc4d9', '.1s', 1.1], ['76%', '#f5c451', '1s', .9], ['86%', '#f08a7c', '.5s', 1.2], ['94%', '#57b585', '1.5s', .8]] as [$left, $color, $delay, $duration])
                <span class="betly-ribbon" style="left: {{ $left }}; background: {{ $color }}; animation-delay: {{ $delay }}; animation-duration: {{ $duration + 1.5 }}s;"></span>
            @endforeach
        </div>

        <div class="relative px-6 pb-6 pt-8 text-center sm:px-8 sm:pb-8 sm:pt-9">
            <div class="relative mx-auto mb-5 grid h-32 w-32 place-items-center">
                <span class="betly-trophy-halo absolute inset-0 rounded-full bg-[radial-gradient(circle,rgba(245,196,81,.34),rgba(245,196,81,.05)_58%,transparent_72%)]"></span>
                <span class="absolute inset-3 rounded-full border border-amber-200/25"></span>
                <span class="absolute inset-6 rounded-full bg-gradient-to-br from-amber-200/25 via-amber-300/10 to-transparent ring-1 ring-amber-200/40"></span>
                <span class="absolute left-2 top-2 h-1.5 w-1.5 rounded-full bg-amber-200 betly-sparkle"></span>
                <span class="absolute right-3 top-4 h-1 w-1 rounded-full bg-emerald-300 betly-sparkle" style="animation-delay:.5s"></span>
                <span class="absolute bottom-3 left-4 h-1 w-1 rounded-full bg-amber-200 betly-sparkle" style="animation-delay:.9s"></span>
                <span class="betly-trophy-float relative grid h-20 w-20 place-items-center rounded-2xl bg-gradient-to-br from-amber-200 via-amber-300 to-amber-500 text-[#33240a] shadow-[0_14px_35px_rgba(245,196,81,.3)]">
                    <svg viewBox="0 0 48 48" fill="none" aria-hidden="true" class="h-11 w-11">
                        <path d="M15 8h18v7c0 7.2-3.7 12-9 12s-9-4.8-9-12V8Z" fill="currentColor" fill-opacity=".92"/>
                        <path d="M15 11H9.5v3.5c0 4.3 2.4 7 6.4 7.5M33 11h5.5v3.5c0 4.3-2.4 7-6.4 7.5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
                        <path d="M24 27v6m-7 7h14m-11 0c0-4 1.7-7 4-7s4 3 4 7" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="m24 12.5 1.3 2.7 3 .4-2.2 2.1.5 3-2.6-1.4-2.6 1.4.5-3-2.2-2.1 3-.4 1.3-2.7Z" fill="#fff7dc" fill-opacity=".85"/>
                    </svg>
                </span>
            </div>

            <div class="inline-flex items-center gap-1.5 rounded-full border border-amber-200/25 bg-amber-200/[0.08] px-3 py-1 text-[9px] font-bold uppercase tracking-[0.2em] text-amber-200">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-300"></span>
                Winning slip
            </div>

            <h2 id="slip-celebration-title" class="mt-3 font-display text-[32px] font-extrabold tracking-[-0.03em] text-white sm:text-[36px]">
                Every leg landed.
            </h2>
            <p class="mx-auto mt-2 max-w-sm text-[13px] leading-relaxed text-slate-300/90 sm:text-sm">
                Your {{ $slip->bookmaker?->name ?? 'bookmaker' }} slip is a winner — all selections settled in your favour.
            </p>

            <div class="mt-6 grid grid-cols-3 gap-2.5 rounded-2xl border border-white/[0.08] bg-white/[0.035] p-3 text-left sm:gap-3">
                <div class="rounded-xl bg-black/20 px-3 py-2.5">
                    <p class="text-[8px] font-bold uppercase tracking-[0.14em] text-slate-500">Slip</p>
                    <p class="mt-1 font-mono text-sm font-bold text-white">#{{ $slip->id }}</p>
                </div>
                <div class="rounded-xl bg-black/20 px-3 py-2.5">
                    <p class="text-[8px] font-bold uppercase tracking-[0.14em] text-slate-500">Total odds</p>
                    <p class="mt-1 font-mono text-sm font-bold text-amber-200">{{ $slip->total_odds ? number_format((float) $slip->total_odds, 2) : '—' }}</p>
                </div>
                <div class="rounded-xl bg-black/20 px-3 py-2.5">
                    <p class="text-[8px] font-bold uppercase tracking-[0.14em] text-slate-500">Legs won</p>
                    <p class="mt-1 font-mono text-sm font-bold text-emerald-300">{{ $slip->selections_count }}/{{ $slip->selections_count }}</p>
                </div>
            </div>

            <div class="mt-5 flex flex-col gap-2.5 sm:flex-row">
                <a href="{{ route('slips.show', $slip->share_token) }}" class="group inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-b from-amber-200 to-amber-400 px-4 text-xs font-bold text-[#2a1d06] shadow-[0_10px_25px_rgba(245,196,81,.18)] transition hover:from-amber-100 hover:to-amber-300">
                    <i data-lucide="trophy" class="h-4 w-4"></i>
                    View winning slip
                </a>
                <form method="POST" action="{{ route('slips.celebrate', $slip->share_token) }}" class="flex-1">
                    @csrf
                    <button type="submit" class="inline-flex h-11 w-full items-center justify-center rounded-xl border border-white/15 bg-white/[0.04] px-4 text-xs font-semibold text-slate-200 transition hover:border-white/25 hover:bg-white/[0.08]">
                        Keep celebrating
                    </button>
                </form>
            </div>
            <p class="mt-3 text-[9px] leading-relaxed text-slate-500">All legs settled as won or void, including any void legs.</p>
        </div>
    </div>
</div>
