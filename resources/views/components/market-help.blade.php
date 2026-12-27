@props(['market'])

@php
    $marketName = (string) ($market->name ?? 'Market');
    $description = trim((string) ($market->description ?? ''));

    if ($description === '') {
        $description = 'Model probabilities for '.$marketName.'. Odds and settlement follow the bookmaker rules for this market.';
    }

    $category = \App\Support\MarketUi::categories()[$market->category ?? ''] ?? ($market->category ?? 'Market');
@endphp

<span
    class="relative inline-flex shrink-0 items-center align-middle"
    x-data="{ open: false }"
    @keydown.escape.window="open = false"
>
    <button
        type="button"
        @click.stop.prevent="open = true"
        class="grid h-4 w-4 place-items-center rounded-full text-slate-500 transition hover:bg-white/10 hover:text-slate-200"
        title="What is {{ $marketName }}?"
        aria-label="Explain {{ $marketName }}"
        :aria-expanded="open.toString()"
    >
        <i data-lucide="info" class="h-3 w-3"></i>
    </button>

    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            x-transition.opacity.duration.150ms
            class="fixed inset-0 z-[220] flex items-center justify-center bg-black/55 p-4 backdrop-blur-sm"
            @click.self="open = false"
            role="dialog"
            aria-modal="true"
            aria-label="{{ $marketName }} information"
        >
            <div class="w-full max-w-xs rounded-2xl border border-white/10 bg-ink-950 p-4 shadow-2xl">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-mono text-[8px] font-bold uppercase tracking-[0.12em] text-electric-300">{{ $category }}</p>
                        <p class="mt-1 font-display text-[14px] font-bold text-white">{{ $marketName }}</p>
                    </div>
                    <button type="button" @click="open = false" class="shrink-0 text-slate-500 transition hover:text-white" aria-label="Close market explanation">
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>
                <p class="mt-2 text-[11px] leading-relaxed text-slate-400">{{ $description }}</p>
                <p class="mt-2 text-[9px] leading-relaxed text-slate-600">Probability is a model estimate, not a guarantee. Odds and settlement follow the bookmaker's rules.</p>
            </div>
        </div>
    </template>
</span>
