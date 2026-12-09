@props(['label', 'value', 'icon' => 'activity', 'note' => null, 'tone' => 'electric', 'suffix' => null])

@php
    $tones = [
        'electric' => 'text-electric-300',
        'sky' => 'text-sky-300',
        'amber' => 'text-amber-300',
        'rose' => 'text-rose-300',
        'slate' => 'text-slate-400',
    ];
    $toneClass = $tones[$tone] ?? $tones['electric'];
@endphp

<div {{ $attributes->merge(['class' => 'surface px-4 py-4']) }}>
    <div class="flex items-start justify-between gap-3">
        <p class="font-mono text-[9px] font-medium uppercase tracking-[0.14em] text-slate-500">{{ $label }}</p>
        <i data-lucide="{{ $icon }}" class="h-3.5 w-3.5 {{ $toneClass }} opacity-70"></i>
    </div>
    <div class="mt-3 flex items-baseline gap-1.5">
        <span class="data-value tabular">{{ $value }}</span>
        @if ($suffix)
            <span class="font-mono text-[11px] text-slate-500">{{ $suffix }}</span>
        @endif
    </div>
    @if ($note)
        <p class="mt-1.5 text-[10px] leading-relaxed text-slate-500">{{ $note }}</p>
    @endif
</div>
