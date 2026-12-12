@extends('layouts.dashboard')

@section('title', 'Saved predictions')

@section('dashboard')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Saved predictions</h2>
            <p class="mt-1 text-xs text-slate-500">Your bookmarked model picks. Results update automatically when fixtures settle.</p>
        </div>
        <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm"><i data-lucide="plus" class="h-3.5 w-3.5"></i> Find predictions</a>
    </div>

    @if ($saved->isNotEmpty())
        <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($saved as $item)
                @php
                    $prediction = $item->prediction;
                    $fixture = $prediction->fixture;
                    $resultStatus = $prediction->result?->status;
                @endphp
                <div class="surface flex flex-col p-4">
                    <div class="flex items-center justify-between gap-2">
                        <p class="truncate text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ $fixture->league->name }}</p>
                        <span class="badge {{ $resultStatus?->badgeClasses() ?? 'border-sky-400/20 bg-sky-400/10 text-sky-300 ring-sky-400/25' }}">{{ $resultStatus?->label() ?? 'Pending' }}</span>
                    </div>
                    <a href="{{ route('predictions.show', $fixture) }}" class="mt-3 block text-sm font-semibold text-white hover:text-electric-200">{{ $fixture->fixtureLabel() }}</a>
                    <p class="mt-0.5 text-[10px] text-slate-500">{{ $fixture->kickoff_at->format('D j M, H:i') }}</p>

                    <div class="mt-3 rounded-lg border border-white/[0.06] bg-white/[0.025] p-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-[10px] text-slate-500">{{ $prediction->market->name }}</p>
                                <p class="truncate text-xs font-semibold text-white">{{ $prediction->outcome_label }}</p>
                            </div>
                            <span class="font-mono text-sm font-bold text-electric-300">{{ number_format((float) $prediction->probability, 1) }}%</span>
                        </div>
                        <x-probability-bar :probability="$prediction->probability" :confidence="$prediction->confidence" class="mt-2" :show-label="false" />
                    </div>

                    <div class="mt-auto flex items-center gap-2 pt-3">
                        <a href="{{ route('predictions.show', $fixture) }}" class="btn-secondary btn-sm flex-1">Analysis</a>
                        @if ($fixture->isPredictionOpen() && ! $prediction->isLocked())
                            <form method="POST" action="{{ route('builder.add', $prediction) }}">
                                @csrf
                                <button type="submit" class="icon-btn h-8 w-8" title="Add to builder"><i data-lucide="plus" class="h-3.5 w-3.5"></i></button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('dashboard.saved.destroy', $prediction) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" title="Remove saved prediction"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-4">{{ $saved->links() }}</div>
    @else
        <x-empty-state class="mt-5" icon="bookmark" title="No saved predictions yet" description="Save any AI recommendation from a match analysis page to track it here." action-label="Browse predictions" :action-url="route('predictions.index')" />
    @endif
@endsection
