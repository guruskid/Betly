@props(['probability' => 0, 'confidence' => null, 'showLabel' => true])

@php
    $value = (float) $probability;
    $confidence = $confidence instanceof \App\Enums\PredictionConfidence
        ? $confidence
        : \App\Enums\PredictionConfidence::tryFrom((string) $confidence) ?? \App\Enums\PredictionConfidence::Low;
@endphp

<div {{ $attributes }}>
    @if ($showLabel)
        <div class="mb-1.5 flex items-center justify-between font-mono text-[9px] uppercase tracking-[0.1em]">
            <span class="text-slate-500">Probability</span>
            <span class="tabular text-slate-300">{{ number_format($value, 1) }}%</span>
        </div>
    @endif
    <div class="relative h-[3px] w-full overflow-hidden bg-white/[0.07]">
        <div class="absolute inset-y-0 left-0 {{ $confidence->barClasses() }} transition-all duration-700" style="width: {{ min(100, max(0, $value)) }}%"></div>
    </div>
</div>
