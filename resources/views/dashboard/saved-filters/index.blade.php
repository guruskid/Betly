@extends('layouts.dashboard')

@section('title', 'Saved filters')

@section('dashboard')
    <div class="grid gap-6 lg:grid-cols-[0.75fr_1.25fr]">
        <form method="POST" action="{{ route('saved-filters.store') }}" class="surface h-fit p-5">
            @csrf
            <h1 class="font-display text-lg font-bold text-white">Save current filters</h1>
            <p class="mt-1 text-[11px] text-slate-500">Name this set of prediction filters for quick access.</p>
            <div class="mt-4">
                <label class="label" for="saved_filter_name">Name</label>
                <input id="saved_filter_name" name="name" class="input" maxlength="80" required value="{{ old('name') }}">
            </div>
            <div class="mt-3">
                <label class="label" for="saved_filter_query">Search</label>
                <input id="saved_filter_query" name="filters[q]" class="input" maxlength="100" value="{{ old('filters.q') }}">
            </div>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <div>
                    <label class="label" for="saved_filter_market">Market code</label>
                    <input id="saved_filter_market" name="filters[market]" class="input" value="{{ old('filters.market') }}">
                </div>
                <div>
                    <label class="label" for="saved_filter_confidence">Confidence</label>
                    <select id="saved_filter_confidence" name="filters[confidence]" class="select">
                        <option value="">Any</option>
                        <option value="high">High</option>
                        <option value="medium">Medium</option>
                        <option value="low">Low</option>
                    </select>
                </div>
            </div>
            <button class="btn-primary btn-sm mt-5 w-full">Save filter</button>
        </form>

        <div class="space-y-3">
            @forelse ($savedFilters as $savedFilter)
                <article class="surface flex items-center gap-3 p-4">
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-white">{{ $savedFilter->name }}</p>
                        <p class="mt-1 text-[10px] text-slate-500">{{ implode(' · ', array_filter($savedFilter->filters, fn ($value) => filled($value))) }}</p>
                    </div>
                    <a href="{{ route('predictions.index', $savedFilter->filters) }}" class="btn-secondary btn-sm">Apply</a>
                    <form method="POST" action="{{ route('saved-filters.destroy', $savedFilter) }}">
                        @csrf
                        @method('DELETE')
                        <button class="icon-btn h-8 w-8" aria-label="Delete {{ $savedFilter->name }}"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                    </form>
                </article>
            @empty
                <div class="surface p-10 text-center text-xs text-slate-500">No saved filters yet.</div>
            @endforelse
        </div>
    </div>
@endsection
