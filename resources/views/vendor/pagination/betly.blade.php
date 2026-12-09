@php
    $hasTotal = method_exists($paginator, 'total');
    $hasElements = isset($elements) && is_array($elements);
@endphp

@if ($paginator->hasPages() || ($hasTotal && $paginator->total() > 0))
    <div class="mt-6 flex flex-col items-center justify-between gap-3 rounded-xl border border-white/[0.07] bg-white/[0.025] px-4 py-3 sm:flex-row">
        <p class="text-[11px] text-slate-500">
            @if ($hasTotal)
                Showing <span class="font-semibold text-slate-300">{{ $paginator->firstItem() ?? 0 }}</span>–<span class="font-semibold text-slate-300">{{ $paginator->lastItem() ?? 0 }}</span>
                of <span class="font-semibold text-slate-300">{{ number_format($paginator->total()) }}</span>
            @else
                Page <span class="font-semibold text-slate-300">{{ $paginator->currentPage() }}</span>
            @endif
        </p>

        @if ($paginator->hasPages())
            <nav class="flex items-center gap-1" aria-label="Pagination">
                @if ($paginator->onFirstPage())
                    <span class="icon-btn h-8 w-8 cursor-not-allowed opacity-40"><i data-lucide="chevron-left" class="h-4 w-4"></i></span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" class="icon-btn h-8 w-8" rel="prev" aria-label="Previous page"><i data-lucide="chevron-left" class="h-4 w-4"></i></a>
                @endif

                @if ($hasElements)
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <span class="grid h-8 w-8 place-items-center text-xs text-slate-600">{{ $element }}</span>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span class="grid h-8 min-w-8 place-items-center rounded-lg bg-electric-400 px-2 text-xs font-bold text-ink-950">{{ $page }}</span>
                                @else
                                    <a href="{{ $url }}" class="grid h-8 min-w-8 place-items-center rounded-lg border border-white/10 bg-white/[0.03] px-2 text-xs font-medium text-slate-300 transition hover:border-electric-400/30 hover:text-white">{{ $page }}</a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach
                @else
                    <span class="grid h-8 min-w-8 place-items-center rounded-lg bg-electric-400 px-2 text-xs font-bold text-ink-950">{{ $paginator->currentPage() }}</span>
                @endif

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" class="icon-btn h-8 w-8" rel="next" aria-label="Next page"><i data-lucide="chevron-right" class="h-4 w-4"></i></a>
                @else
                    <span class="icon-btn h-8 w-8 cursor-not-allowed opacity-40"><i data-lucide="chevron-right" class="h-4 w-4"></i></span>
                @endif
            </nav>
        @endif
    </div>
@endif
