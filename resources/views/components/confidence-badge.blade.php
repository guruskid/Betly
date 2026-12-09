@props(['confidence' => null])

@php
    $confidence = $confidence instanceof \App\Enums\PredictionConfidence
        ? $confidence
        : \App\Enums\PredictionConfidence::tryFrom((string) $confidence) ?? \App\Enums\PredictionConfidence::Low;
@endphp

<span {{ $attributes->merge(['class' => 'badge '.$confidence->badgeClasses()]) }}>
    <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
    {{ $confidence->label() }} confidence
</span>
