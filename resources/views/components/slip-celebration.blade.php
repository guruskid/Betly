@props(['slip'])

@once
    <style>
        @keyframes betlyPop { 0% { transform: scale(.72) translateY(18px); opacity: 0; } 70% { transform: scale(1.04) translateY(-2px); opacity: 1; } 100% { transform: scale(1) translateY(0); opacity: 1; } }
        @keyframes betlyConfetti { 0% { transform: translateY(-18px) rotate(0deg); opacity: 1; } 100% { transform: translateY(260px) rotate(520deg); opacity: 0; } }
        .betly-celebrate-card { animation: betlyPop .55s cubic-bezier(.22,1,.36,1) both; }
        .betly-confetti { position: absolute; top: -12px; width: 8px; height: 14px; border-radius: 2px; animation: betlyConfetti 2.2s linear infinite; }
    </style>
@endonce

<div class="fixed inset-0 z-[120] flex items-center justify-center bg-ink-950/80 px-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="slip-celebration-title">
    <div class="betly-celebrate-card relative w-full max-w-md overflow-hidden rounded-3xl border border-amber-300/30 bg-gradient-to-b from-[#173224] via-[#111b16] to-[#0c120e] p-6 text-center shadow-2xl sm:p-8">
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            @foreach ([['8%', '#f5c451', '0s'], ['18%', '#57b585', '.3s'], ['30%', '#f5c451', '.8s'], ['44%', '#f08a7c', '.15s'], ['57%', '#57b585', '.55s'], ['69%', '#f5c451', '.95s'], ['81%', '#8cc4d9', '.4s'], ['92%', '#f5c451', '.7s']] as [$left, $color, $delay])
                <span class="betly-confetti" style="left: {{ $left }}; background: {{ $color }}; animation-delay: {{ $delay }};"></span>
            @endforeach
        </div>

        <div class="relative mx-auto grid h-24 w-24 place-items-center rounded-full bg-gradient-to-br from-amber-300/30 via-amber-400/10 to-transparent ring-1 ring-amber-300/40">
            <i data-lucide="trophy" class="h-12 w-12 text-amber-300"></i>
        </div>

        <p class="mt-5 font-mono text-[10px] font-bold uppercase tracking-[0.22em] text-amber-300">All selections won</p>
        <h2 id="slip-celebration-title" class="mt-2 font-display text-3xl font-extrabold tracking-tight text-white">Congratulations!</h2>
        <p class="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-slate-300">
            Your {{ $slip->bookmaker?->name ?? 'bookmaker' }} slip #{{ $slip->id }} won every leg.
            @if ($slip->total_odds)
                Total odds <span class="font-mono font-bold text-amber-200">{{ number_format((float) $slip->total_odds, 2) }}</span>.
            @endif
        </p>

        <div class="relative mt-6 flex flex-col gap-2">
            <a href="{{ route('slips.show', $slip->share_token) }}" class="btn-primary w-full">
                <i data-lucide="trophy" class="h-4 w-4"></i> View winning slip
            </a>
            <form method="POST" action="{{ route('slips.celebrate', $slip->share_token) }}">
                @csrf
                <button type="submit" class="btn-secondary w-full">Keep celebrating</button>
            </form>
        </div>
    </div>
</div>
