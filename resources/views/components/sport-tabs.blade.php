@props(['route', 'active' => null])

@php
    $sports = \App\Support\SportCatalog::enabled();
    $activeSport = \App\Support\SportCatalog::resolve($active ?? request('sport'));
    $query = collect(request()->query())
        ->except(['sport', 'page'])
        ->filter(fn ($value) => $value !== null && $value !== '')
        ->all();
@endphp

<nav {{ $attributes->merge(['class' => 'sport-tabs']) }} aria-label="Sports">
    @foreach ($sports as $key => $label)
        <a
            href="{{ route($route, array_merge($query, ['sport' => $key])) }}"
            data-ajax="true"
            @if ($key === $activeSport) aria-current="page" @endif
            class="sport-tab {{ $key === $activeSport ? 'is-active' : '' }}"
        >
            <span class="sport-tab-icon">
                <x-sport-icon :sport="$key" class="sport-tab-svg" />
            </span>
            <span class="sport-tab-label">{{ $label }}</span>
        </a>
    @endforeach
</nav>
