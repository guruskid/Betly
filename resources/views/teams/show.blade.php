@extends('layouts.app')

@section('title', $team->name.' team predictions, form & fixtures — Betly')
@section('description', 'AI football predictions, upcoming fixtures, recent form, results and league standings for '.$team->name.($team->country ? ' ('.$team->country.')' : '').'.')

@php
    $teamImage = $team->logo_url
        ? (\Illuminate\Support\Str::startsWith($team->logo_url, ['http://', 'https://']) ? $team->logo_url : asset($team->logo_url))
        : asset('favicon.svg');
@endphp
@include('partials.meta', [
    'canonicalUrl' => route('teams.show', $team),
    'socialImage' => $teamImage,
    'structuredData' => [
        [
            '@context' => 'https://schema.org',
            '@type' => 'SportsTeam',
            'name' => $team->name,
            'url' => route('teams.show', $team),
            'image' => $teamImage,
        ],
        \App\Support\SeoStructuredData::breadcrumbs([
            ['name' => 'Home', 'url' => route('home')],
            ['name' => $team->name, 'url' => route('teams.show', $team)],
        ]),
    ],
])

@section('content')
    <div class="shell py-6">
        <nav class="mb-3 flex items-center gap-2 text-[10px] text-slate-500" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-slate-200">Home</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <span class="truncate text-slate-300">{{ $team->name }}</span>
        </nav>
        <section class="brand-band rounded-xl p-6">
            <div class="flex flex-wrap items-center gap-4">
                <x-team-crest :team="$team" size="lg" />
                <div class="min-w-0">
                    <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">Team profile · {{ $team->country ?: 'Football' }}</p>
                    <h1 class="mt-1 font-display text-3xl font-bold text-[#f7f5ee]">{{ $team->name }}</h1>
                    <p class="mt-1 text-[11px] text-[#9ebbaa]">{{ $team->venue ?: 'Venue not listed' }}@if ($team->founded) · Founded {{ $team->founded }}@endif</p>
                </div>
                @auth
                    <form method="POST" action="{{ route('follows.toggle', ['type' => 'team', 'id' => $team->id]) }}" class="ml-auto">
                        @csrf
                        <button class="{{ $isFollowing ? 'btn-secondary' : 'btn-primary' }} btn-sm">
                            <i data-lucide="{{ $isFollowing ? 'check' : 'bell' }}" class="h-3.5 w-3.5"></i>
                            {{ $isFollowing ? 'Following' : 'Follow team' }}
                        </button>
                    </form>
                @endauth
            </div>
        </section>

        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
            <main class="space-y-4">
                <section class="surface p-4">
                    <h2 class="font-display text-lg font-bold text-slate-100">Upcoming fixtures</h2>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @forelse ($upcomingFixtures as $fixture)
                            <x-match-card :fixture="$fixture" />
                        @empty
                            <x-empty-state class="sm:col-span-2" icon="calendar" title="No upcoming fixtures" description="This team has no upcoming match in the current dataset." />
                        @endforelse
                    </div>
                </section>

                <section class="surface p-4">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-display text-lg font-bold text-slate-100">Recent predictions</h2>
                        <a href="{{ route('predictions.index', ['q' => $team->name]) }}" class="text-[10px] font-semibold text-[#1d7047]">Browse all</a>
                    </div>
                    <div class="mt-3 divide-y divide-[#edf0eb]">
                        @forelse ($recentPredictions as $prediction)
                            <a href="{{ route('predictions.show', $prediction->fixture) }}" class="flex items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <p class="truncate text-[11px] font-semibold text-slate-200">{{ $prediction->fixture->fixtureLabel() }}</p>
                                    <p class="mt-0.5 truncate text-[9px] text-slate-500">{{ $prediction->market->name }} · {{ $prediction->outcome_label }}</p>
                                </div>
                                <span class="shrink-0 font-mono text-[12px] font-bold text-[#1d7047]">{{ number_format((float) $prediction->probability, 1) }}%</span>
                            </a>
                        @empty
                            <p class="py-5 text-center text-[10px] text-slate-500">No publicly available recent predictions.</p>
                        @endforelse
                    </div>
                </section>

                <section class="surface p-4">
                    <h2 class="font-display text-lg font-bold text-slate-100">Recent results</h2>
                    <div class="mt-3 divide-y divide-[#edf0eb]">
                        @forelse ($recentFixtures as $fixture)
                            <div class="flex items-center justify-between gap-3 py-2.5 text-[10px]">
                                <span class="w-16 text-slate-500">{{ $fixture->kickoff_at->format('d M') }}</span>
                                <span class="min-w-0 flex-1 truncate text-slate-300">{{ $fixture->homeTeam->short_name ?: $fixture->homeTeam->name }} vs {{ $fixture->awayTeam->short_name ?: $fixture->awayTeam->name }}</span>
                                <span class="rounded bg-[#f5f7f4] px-2 py-1 font-bold tabular text-slate-200">{{ $fixture->scoreline() }}</span>
                            </div>
                        @empty
                            <p class="py-5 text-center text-[10px] text-slate-500">No recent completed matches.</p>
                        @endforelse
                    </div>
                </section>
            </main>

            <aside class="space-y-4">
                <section class="surface p-4">
                    <h2 class="font-display text-base font-bold text-slate-100">Recent form</h2>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @forelse ($team->form as $form)
                            <span class="grid h-7 w-7 place-items-center rounded text-[9px] font-bold {{ $form->result === 'W' ? 'bg-[#e6f1e9] text-[#1d7047]' : ($form->result === 'D' ? 'bg-[#f6efdf] text-amber-700' : 'bg-[#f8e7e7] text-rose-600') }}" title="{{ $form->goals_for }}–{{ $form->goals_against }}">{{ $form->result }}</span>
                        @empty
                            <p class="text-[10px] text-slate-500">No recent form entries.</p>
                        @endforelse
                    </div>
                </section>

                <section class="surface p-4">
                    <h2 class="font-display text-base font-bold text-slate-100">Standings</h2>
                    <div class="mt-3 space-y-3">
                        @forelse ($team->standings as $standing)
                            <a href="{{ route('leagues.show', $standing->league) }}" class="flex items-center justify-between gap-2 text-[10px]">
                                <span class="min-w-0 truncate text-slate-400">{{ $standing->league->name }}</span>
                                <span class="shrink-0 font-semibold text-slate-200">#{{ $standing->position ?? '—' }} · {{ $standing->points }} pts</span>
                            </a>
                        @empty
                            <p class="text-[10px] text-slate-500">No standings available.</p>
                        @endforelse
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
