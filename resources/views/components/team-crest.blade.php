@props(['team', 'size' => 'md', 'showRing' => true])

@php
    $sizes = [
        'xs' => 'h-6 w-6 text-[8px]',
        'sm' => 'h-8 w-8 text-[9px]',
        'md' => 'h-11 w-11 text-[10px]',
        'lg' => 'h-14 w-14 text-xs',
        'xl' => 'h-[72px] w-[72px] text-sm',
    ];
    $sizeClass = $sizes[$size] ?? $sizes['md'];
    $initials = collect(preg_split('/\s+/', trim($team->short_name ?: $team->name)))
        ->filter()
        ->take(2)
        ->map(fn ($word) => mb_substr($word, 0, 1))
        ->implode('');
@endphp

<div {{ $attributes->merge(['class' => 'relative grid '.$sizeClass.' shrink-0 place-items-center overflow-hidden rounded-[4px] bg-white/[0.025] '.($showRing ? 'border border-white/[0.09]' : '')]) }}>
    @if ($team->logo_url)
        <img
            src="{{ $team->logo_url }}"
            alt="{{ $team->name }} crest"
            class="h-[86%] w-[86%] object-contain"
            loading="lazy"
            onerror="this.style.display='none'; this.nextElementSibling.style.display='block';"
        >
        <span class="hidden font-mono font-medium text-slate-400">{{ $initials }}</span>
    @else
        <span class="font-mono font-medium text-slate-400">{{ $initials }}</span>
    @endif
</div>
