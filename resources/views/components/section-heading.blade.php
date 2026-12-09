@props(['eyebrow' => null, 'title', 'description' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4 border-t border-white/[0.08] pt-5 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="max-w-2xl">
        @if ($eyebrow)
            <p class="kicker">{{ $eyebrow }}</p>
        @endif
        <h2 class="mt-3 font-display text-[28px] font-bold leading-[1.1] tracking-tight text-slate-100 sm:text-[32px]">{{ $title }}</h2>
        @if ($description)
            <p class="mt-2 max-w-xl text-[13px] leading-relaxed text-slate-500">{{ $description }}</p>
        @endif
    </div>
    @if (! $slot->isEmpty())
        <div class="flex shrink-0 items-center gap-2">{{ $slot }}</div>
    @endif
</div>
