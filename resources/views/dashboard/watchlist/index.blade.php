@extends('layouts.dashboard')

@section('title', 'Watchlist')

@section('dashboard')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="kicker">Follow every kickoff</p>
            <h1 class="mt-2 font-display text-xl font-bold text-white">Watched fixtures</h1>
            <p class="mt-1 text-xs text-slate-500">{{ $fixtures->total() }} upcoming {{ Str::plural('fixture', $fixtures->total()) }} on your watchlist.</p>
        </div>
        <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm"><i data-lucide="plus" class="h-3.5 w-3.5"></i> Add fixtures</a>
    </div>

    @if ($fixtures->isNotEmpty())
        @php
            $grouped = $fixtures->getCollection()->groupBy(fn ($fixture) => $fixture->kickoff_at->toDateString());
        @endphp
        <div class="mt-5 space-y-6">
            @foreach ($grouped as $date => $dayFixtures)
                <section>
                    <div class="flex items-center gap-3">
                        <h2 class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">
                            {{ \Illuminate\Support\Carbon::parse($date)->isToday() ? 'Today' : (\Illuminate\Support\Carbon::parse($date)->isTomorrow() ? 'Tomorrow' : \Illuminate\Support\Carbon::parse($date)->format('D j M')) }}
                        </h2>
                        <span class="h-px flex-1 bg-white/[0.06]"></span>
                        <span class="text-[9px] text-slate-600">{{ $dayFixtures->count() }} {{ Str::plural('match', $dayFixtures->count()) }}</span>
                    </div>
                    <div class="mt-3 space-y-2.5">
                        @foreach ($dayFixtures as $fixture)
                            @php
                                $prediction = $fixture->recommendedPredictions->sortByDesc('probability')->first();
                            @endphp
                            <article class="surface flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                                <div class="flex min-w-0 flex-1 items-center gap-3">
                                    <div class="flex -space-x-2">
                                        <x-team-crest :team="$fixture->homeTeam" size="sm" />
                                        <x-team-crest :team="$fixture->awayTeam" size="sm" />
                                    </div>
                                    <div class="min-w-0">
                                        <a href="{{ route('predictions.show', $fixture) }}" class="block truncate text-xs font-semibold text-white hover:text-electric-200">
                                            {{ $fixture->fixtureLabel() }}
                                        </a>
                                        <p class="mt-0.5 truncate text-[10px] text-slate-500">
                                            {{ $fixture->league->name }} · {{ $fixture->kickoff_at->format('H:i') }}
                                            @if ($fixture->venue) · {{ $fixture->venue }} @endif
                                        </p>
                                    </div>
                                </div>
                                @if ($prediction)
                                    <div class="flex items-center justify-between gap-4 pl-11 sm:pl-0">
                                        <div class="min-w-0 text-right sm:max-w-48">
                                            <p class="truncate text-[11px] font-medium text-slate-300">{{ $prediction->outcome_label }}</p>
                                            <p class="truncate text-[9px] text-slate-500">{{ $prediction->market->name }}</p>
                                        </div>
                                        <span class="shrink-0 font-mono text-xs font-semibold text-electric-300">{{ number_format((float) $prediction->probability, 1) }}%</span>
                                    </div>
                                @else
                                    <p class="pl-11 text-[10px] text-slate-600 sm:pl-0">No recommendation yet</p>
                                @endif
                                <div class="flex items-center justify-end gap-2 pl-11 sm:pl-0">
                                    @if ($prediction && $fixture->isPredictionOpen() && ! $prediction->isLocked())
                                        <form method="POST" action="{{ route('builder.add', $prediction) }}">
                                            @csrf
                                            <button type="submit" class="icon-btn h-8 w-8" title="Add to builder"><i data-lucide="plus" class="h-3.5 w-3.5"></i></button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('watchlist.toggle', $fixture) }}">
                                        @csrf
                                        <button class="btn-secondary btn-sm"><i data-lucide="eye-off" class="h-3.5 w-3.5"></i> Remove</button>
                                    </form>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        <div class="mt-5">{{ $fixtures->links() }}</div>
    @else
        <div class="surface mt-5 p-10 text-center">
            <i data-lucide="eye" class="mx-auto h-5 w-5 text-slate-600"></i>
            <p class="mt-2 text-xs text-slate-500">Your watchlist is empty.</p>
            <p class="mt-1 text-[10px] text-slate-600">Open a match analysis and tap Watch to follow it here.</p>
            <a href="{{ route('predictions.index') }}" class="btn-primary btn-sm mt-4">Browse fixtures</a>
        </div>
    @endif
@endsection
