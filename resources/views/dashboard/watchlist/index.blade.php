@extends('layouts.dashboard')

@section('title', 'Watchlist')

@section('dashboard')
    <div>
        <p class="kicker">Follow every kickoff</p>
        <h1 class="mt-2 font-display text-xl font-bold text-white">Watched fixtures</h1>
        <p class="mt-1 text-xs text-slate-500">Upcoming matches you have added to your watchlist.</p>
    </div>

    <div class="mt-5 grid gap-3">
        @forelse ($fixtures as $fixture)
            <article class="surface flex items-center gap-4 p-4">
                <div class="min-w-0 flex-1">
                    <a href="{{ route('predictions.show', $fixture) }}" class="text-xs font-semibold text-white hover:text-electric-200">
                        {{ $fixture->fixtureLabel() }}
                    </a>
                    <p class="mt-1 text-[10px] text-slate-500">
                        {{ $fixture->league->name }} · {{ $fixture->kickoff_at->format('D, d M · H:i') }}
                    </p>
                </div>
                @if ($prediction = $fixture->recommendedPredictions->sortByDesc('probability')->first())
                    <span class="font-mono text-xs font-semibold text-electric-300">{{ number_format((float) $prediction->probability, 1) }}%</span>
                @endif
                <form method="POST" action="{{ route('watchlist.toggle', $fixture) }}">
                    @csrf
                    <button class="btn-secondary btn-sm">Remove</button>
                </form>
            </article>
        @empty
            <div class="surface p-10 text-center">
                <p class="text-xs text-slate-500">Your watchlist is empty.</p>
                <a href="{{ route('predictions.index') }}" class="btn-primary btn-sm mt-4">Browse fixtures</a>
            </div>
        @endforelse
    </div>

    <div class="mt-5">{{ $fixtures->links() }}</div>
@endsection
