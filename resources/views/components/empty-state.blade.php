@props(['icon' => 'search', 'title', 'description' => null, 'actionLabel' => null, 'actionUrl' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center border border-dashed border-white/[0.1] px-6 py-14 text-center']) }}>
    <i data-lucide="{{ $icon }}" class="h-5 w-5 text-slate-600"></i>
    <h3 class="mt-4 font-display text-xl font-bold text-slate-200">{{ $title }}</h3>
    @if ($description)
        <p class="mt-2 max-w-md text-[13px] leading-relaxed text-slate-500">{{ $description }}</p>
    @endif
    @if ($actionLabel && $actionUrl)
        <a href="{{ $actionUrl }}" class="btn-secondary btn-sm mt-5">{{ $actionLabel }}</a>
    @endif
</div>
