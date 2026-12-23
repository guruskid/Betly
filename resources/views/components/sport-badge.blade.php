@props(['sport'])

@php
    $sportKey = \App\Support\SportCatalog::resolve($sport);
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full border border-[#e2e6e0] bg-[#f7f7f2] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.08em] text-[#1d7047]']) }} data-sport-badge="{{ $sportKey }}">
    <x-sport-icon :sport="$sportKey" />
    {{ \App\Support\SportCatalog::label($sportKey) }}
</span>
