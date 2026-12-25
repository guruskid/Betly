@props(['sport'])

<svg {{ $attributes->merge(['class' => 'h-3.5 w-3.5 shrink-0']) }} data-sport-icon="{{ $sport }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($sport)
        @case('football')
            <circle cx="12" cy="12" r="9" />
            <path d="m12 7 3.5 2.5-1.3 4.1H9.8L8.5 9.5 12 7Z" />
            <path d="M12 3v4M4.2 9.3l4.3.2M6.7 18.2l2.7-3.6M17.3 18.2l-2.7-3.6M19.8 9.3l-4.3.2" />
            @break
        @case('basketball')
            <circle cx="12" cy="12" r="9" />
            <path d="M12 3c2.7 2.5 4.2 5.5 4.2 9S14.7 18.5 12 21" />
            <path d="M12 3c-2.7 2.5-4.2 5.5-4.2 9s1.5 6.5 4.2 9" />
            <path d="M3.5 9.2c2.8.8 5.6 1.3 8.5 1.3s5.7-.5 8.5-1.3" />
            <path d="M3.5 14.8c2.8-.8 5.6-1.3 8.5-1.3s5.7.5 8.5 1.3" />
            @break
        @case('tennis')
            <circle cx="12" cy="12" r="9" />
            <path d="M7.2 5.3c2.8 2.1 4.3 4.6 4.3 6.7s-1.5 4.6-4.3 6.7" />
            <path d="M16.8 5.3c-2.8 2.1-4.3 4.6-4.3 6.7s1.5 4.6 4.3 6.7" />
            @break
        @case('table_tennis')
            <path d="M4 16.5 14.5 6a2.5 2.5 0 0 1 3.5 3.5L7.5 20A2.5 2.5 0 0 1 4 16.5Z" />
            <path d="m12.5 8.5 3 3" />
            <circle cx="17.5" cy="18.5" r="1.5" />
            @break
        @case('boxing')
            <path d="M7 8.5c0-2 1.6-3.5 3.7-3.5 1.8 0 3.1 1 3.8 2.5l2.2 4.7c.5 1.1.1 2.4-1 2.9l-1.5.7c-1 .5-2.2.1-2.8-.8l-1.2-1.8" />
            <path d="M5.2 10.2c-.9.5-1.3 1.6-.8 2.5l1.6 3.1c.5.9 1.6 1.3 2.5.8l1.2-.6" />
            <path d="m9.2 9.2 3.6 1.8" />
            @break
        @case('darts')
            <circle cx="12" cy="12" r="2.2" />
            <circle cx="12" cy="12" r="6" />
            <path d="M12 12 19 5M17 5h2v2" />
            @break
        @case('rugby')
            <path d="M5.2 18.8c-2.4-3.7-1.7-8.5 1.8-12S15.1 2.8 18.8 5.2c2.4 3.7 1.7 8.5-1.8 12s-8.1 4-11.8 1.6Z" />
            <path d="m8.5 15.5 7-7" />
            <path d="m10 11 1.8 1.8M12.2 8.8 14 10.6M12.6 13.4l1.8 1.8M14.8 11.2 16.6 13" />
            @break
        @case('ice_hockey')
            <path d="M5 4v10.5A3.5 3.5 0 0 0 8.5 18H14" />
            <path d="M12 15h6" />
            <circle cx="18" cy="19" r="2" />
            @break
        @case('cricket')
            <path d="m5 19 2-5 8-8 2 2-8 8-4 3Z" />
            <path d="m14 5 4 4" />
            <circle cx="18.5" cy="18.5" r="2" />
            @break
        @default
            <circle cx="12" cy="12" r="9" />
            <path d="M8 12h8M12 8v8" />
    @endswitch
</svg>
