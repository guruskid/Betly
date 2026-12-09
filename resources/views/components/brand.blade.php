@props(['compact' => false])

<a href="{{ route('home') }}" class="group inline-flex items-center gap-2.5" aria-label="Betly home">
    <span class="grid h-7 w-7 place-items-center rounded-[4px] border border-white/25 bg-transparent">
        <svg viewBox="0 0 24 24" class="h-4 w-4 text-slate-100" fill="none" aria-hidden="true">
            <path d="M7.5 19V5h6c2.9 0 4.6 1.4 4.6 3.6 0 1.5-.8 2.6-2.1 3.1 1.7.4 2.8 1.7 2.8 3.4 0 2.4-1.9 3.9-5.1 3.9H7.5Z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/>
            <path d="M10.6 8.2h2.2c1.1 0 1.7.5 1.7 1.3 0 .9-.6 1.3-1.7 1.3h-2.2V8.2Zm0 4.4h2.5c1.2 0 1.9.5 1.9 1.4 0 .9-.7 1.4-1.9 1.4h-2.5v-2.8Z" fill="#2e8b5a"/>
        </svg>
    </span>
    <span class="font-display text-[22px] font-bold leading-none tracking-[-0.02em] text-slate-100">Betly</span>
    <span class="hidden border-l border-white/15 pl-2 font-mono text-[8px] uppercase tracking-[0.18em] text-slate-500 sm:inline">Football analytics</span>
</a>
