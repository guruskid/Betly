@props(['compact' => false])

<a href="{{ route('home') }}" class="group inline-flex items-center gap-2.5" aria-label="Betly home">
    <x-brand-mark class="h-6 w-auto shrink-0" />
    <span class="font-display text-[22px] font-bold leading-none tracking-[-0.02em] text-slate-100">Betly</span>
    <span class="hidden border-l border-white/15 pl-2 font-mono text-[8px] uppercase tracking-[0.18em] text-slate-500 sm:inline">Football analytics</span>
</a>
