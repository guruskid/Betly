@extends('layouts.dashboard')

@section('title', 'Saved filters')

@section('dashboard')
    @php
        $value = fn (string $key) => old("filters.$key", $currentFilters[$key] ?? '');
    @endphp

    <div class="grid gap-6 lg:grid-cols-[0.85fr_1.15fr]">
        <form method="POST" action="{{ route('saved-filters.store') }}" class="surface h-fit p-5">
            @csrf
            <div class="flex items-center gap-2">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-electric-400/10 text-electric-300"><i data-lucide="list-filter" class="h-4 w-4"></i></span>
                <div>
                    <h1 class="font-display text-lg font-bold text-white">Save a filter set</h1>
                    <p class="text-[10px] text-slate-500">Reuse your prediction desk view in one click.</p>
                </div>
            </div>

            @if ($errors->any())
                <div class="mt-4 rounded-lg border border-rose-400/25 bg-rose-500/10 p-3 text-[10px] text-rose-200">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="mt-4">
                <label class="label" for="saved_filter_name">Name</label>
                <input id="saved_filter_name" name="name" class="input" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Weekend high confidence">
            </div>
            <div class="mt-3">
                <label class="label" for="saved_filter_query">Search</label>
                <input id="saved_filter_query" name="filters[q]" class="input" maxlength="100" value="{{ $value('q') }}" placeholder="Team or league">
            </div>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="saved_filter_league">League</label>
                    <select id="saved_filter_league" name="filters[league]" class="select">
                        <option value="">All leagues</option>
                        @foreach ($leagues as $league)
                            <option value="{{ $league->id }}" @selected((string) $value('league') === (string) $league->id)>{{ $league->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="saved_filter_market">Market</label>
                    <select id="saved_filter_market" name="filters[market]" class="select">
                        <option value="">All markets</option>
                        @foreach ($markets as $market)
                            <option value="{{ $market->code }}" @selected($value('market') === $market->code)>{{ $market->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="saved_filter_date">Date window</label>
                    <select id="saved_filter_date" name="filters[date]" class="select">
                        <option value="">Any date</option>
                        @foreach (['today' => 'Today', 'tomorrow' => 'Tomorrow', 'weekend' => 'This weekend', 'custom' => 'Custom date'] as $key => $label)
                            <option value="{{ $key }}" @selected($value('date') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="saved_filter_custom_date">Custom date</label>
                    <input id="saved_filter_custom_date" type="date" name="filters[custom_date]" class="input" value="{{ $value('custom_date') }}">
                </div>
            </div>
            <div class="mt-3">
                <label class="label" for="saved_filter_confidence">Confidence</label>
                <select id="saved_filter_confidence" name="filters[confidence]" class="select">
                    <option value="">Any confidence</option>
                    @foreach (['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $key => $label)
                        <option value="{{ $key }}" @selected($value('confidence') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn-primary btn-sm mt-5 w-full"><i data-lucide="bookmark" class="h-3.5 w-3.5"></i> Save filter</button>
            <a href="{{ route('predictions.index') }}" class="btn-ghost btn-sm mt-2 w-full">Open prediction desk</a>
        </form>

        <div>
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-display text-lg font-bold text-white">Your filter sets</h2>
                    <p class="mt-1 text-[11px] text-slate-500">{{ $savedFilters->total() }} saved · apply them to the live desk.</p>
                </div>
            </div>
            <div class="mt-4 space-y-3">
                @forelse ($savedFilters as $savedFilter)
                    @php $filterRows = array_filter($savedFilter->filters, fn ($item) => filled($item)); @endphp
                    <article class="surface p-4">
                        <div class="flex items-start gap-3">
                            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-white/[0.07] bg-white/[0.03] text-slate-400"><i data-lucide="filter" class="h-3.5 w-3.5"></i></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-semibold text-white">{{ $savedFilter->name }}</p>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    @forelse ($filterRows as $key => $item)
                                        <span class="rounded-md border border-white/[0.07] bg-white/[0.03] px-2 py-0.5 text-[9px] text-slate-400">
                                            {{ ucfirst(str_replace('_', ' ', $key)) }}: <span class="font-mono text-slate-300">{{ $item }}</span>
                                        </span>
                                    @empty
                                        <span class="text-[10px] text-slate-500">No filters set</span>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                        <div class="mt-3 flex items-center justify-between gap-2 border-t border-white/[0.06] pt-3">
                            <p class="text-[9px] text-slate-600">Saved {{ $savedFilter->created_at->diffForHumans() }}</p>
                            <div class="flex items-center gap-2">
                                <a href="{{ route('predictions.index', array_filter($savedFilter->filters)) }}" class="btn-secondary btn-sm">Apply</a>
                                <form method="POST" action="{{ route('saved-filters.destroy', $savedFilter) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" aria-label="Delete {{ $savedFilter->name }}"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                </form>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="surface p-10 text-center">
                        <i data-lucide="list-filter" class="mx-auto h-5 w-5 text-slate-600"></i>
                        <p class="mt-2 text-xs text-slate-500">No saved filters yet.</p>
                        <p class="mt-1 text-[10px] text-slate-600">Build a view on the prediction desk, then save it here.</p>
                        <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm mt-4">Browse predictions</a>
                    </div>
                @endforelse
            </div>
            <div class="mt-4">{{ $savedFilters->links() }}</div>
        </div>
    </div>
@endsection
