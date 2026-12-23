@extends('layouts.app')

@section('title', $league->name.' fixtures, standings & predictions — Betly')
@section('description', 'AI football predictions, upcoming fixtures, league standings, team form and recent results for '.$league->name.($league->country ? ' ('.$league->country.')' : '').'.')

@php
    $leagueImage = $league->logo_url
        ? (\Illuminate\Support\Str::startsWith($league->logo_url, ['http://', 'https://']) ? $league->logo_url : asset($league->logo_url))
        : asset('favicon.svg');
@endphp
@include('partials.meta', [
    'canonicalUrl' => route('leagues.show', $league),
    'socialImage' => $leagueImage,
    'structuredData' => [
        [
            '@context' => 'https://schema.org',
            '@type' => 'SportsOrganization',
            'name' => $league->name,
            'url' => route('leagues.show', $league),
            'logo' => $leagueImage,
            'sport' => 'Football',
        ],
        \App\Support\SeoStructuredData::breadcrumbs([
            ['name' => 'Home', 'url' => route('home')],
            ['name' => 'Predictions', 'url' => route('predictions.index')],
            ['name' => $league->name, 'url' => route('leagues.show', $league)],
        ]),
    ],
])

@section('content')
    <div class="shell py-6">
        <nav class="mb-3 flex items-center gap-2 text-[10px] text-slate-500" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-slate-200">Home</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <a href="{{ route('predictions.index') }}" class="hover:text-slate-200">Predictions</a>
            <i data-lucide="chevron-right" class="h-3 w-3"></i>
            <span class="truncate text-slate-300">{{ $league->name }}</span>
        </nav>
        <section class="brand-band rounded-xl p-6">
            <div class="flex flex-wrap items-center gap-4">
                @if ($league->logo_url)
                    <img src="{{ $leagueImage }}" alt="{{ $league->name }} logo" class="h-16 w-16 object-contain">
                @endif
                <div>
                    <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-[#9ebbaa]">{{ $league->country ?: 'Football' }}@if ($league->season) · {{ $league->season }} season @endif</p>
                    <h1 class="mt-1 font-display text-3xl font-bold text-[#f7f5ee]">{{ $league->name }}</h1>
                    <p class="mt-1 text-[11px] text-[#9ebbaa]">Fixtures, standings and prediction coverage from the current dataset.</p>
                </div>
                @auth
                    <form method="POST" action="{{ route('follows.toggle', ['type' => 'league', 'id' => $league->id]) }}" class="ml-auto">
                        @csrf
                        <button class="{{ $isFollowing ? 'btn-secondary' : 'btn-primary' }} btn-sm">
                            <i data-lucide="{{ $isFollowing ? 'check' : 'bell' }}" class="h-3.5 w-3.5"></i>
                            {{ $isFollowing ? 'Following' : 'Follow league' }}
                        </button>
                    </form>
                @endauth
            </div>
        </section>

        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_350px]">
            <main class="space-y-4">
                <section class="surface p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-lg font-bold text-slate-100">Upcoming fixtures</h2>
                        <a href="{{ route('predictions.index', ['league' => $league->id]) }}" class="text-[10px] font-semibold text-[#1d7047]">All predictions</a>
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @forelse ($upcomingFixtures as $fixture)
                            <x-match-card :fixture="$fixture" />
                        @empty
                            <x-empty-state class="sm:col-span-2" icon="calendar" title="No upcoming fixtures" description="No upcoming match is published for this league." />
                        @endforelse
                    </div>
                </section>

                <section class="surface overflow-hidden">
                    <div class="p-4">
                        <h2 class="font-display text-lg font-bold text-slate-100">Standings</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-[10px]">
                            <thead class="bg-[#fafcf9] text-[8px] uppercase tracking-[0.08em] text-slate-500">
                                <tr><th class="px-4 py-2">Pos</th><th class="px-3 py-2">Team</th><th class="px-3 py-2 text-right">P</th><th class="px-3 py-2 text-right">GD</th><th class="px-4 py-2 text-right">Pts</th></tr>
                            </thead>
                            <tbody class="divide-y divide-[#edf0eb]">
                                @forelse ($league->standings as $standing)
                                    <tr>
                                        <td class="px-4 py-2 font-semibold text-slate-500">{{ $standing->position ?? '—' }}</td>
                                        <td class="px-3 py-2"><a href="{{ route('teams.show', $standing->team) }}" class="font-semibold text-slate-200 hover:text-[#1d7047]">{{ $standing->team->name }}</a></td>
                                        <td class="px-3 py-2 text-right text-slate-500">{{ $standing->played }}</td>
                                        <td class="px-3 py-2 text-right text-slate-500">{{ $standing->goals_for - $standing->goals_against }}</td>
                                        <td class="px-4 py-2 text-right font-bold text-slate-200">{{ $standing->points }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No standings available.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="surface p-4">
                    <h2 class="font-display text-lg font-bold text-slate-100">Recent predictions</h2>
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
            </main>

            <aside class="space-y-4">
                <section class="surface p-4">
                    <h2 class="font-display text-base font-bold text-slate-100">Team form</h2>
                    <div class="mt-3 space-y-3">
                        @forelse ($recentForm as $entries)
                            <div>
                                <p class="mb-1.5 truncate text-[10px] font-semibold text-slate-300">{{ $entries->first()->team->name }}</p>
                                <div class="flex gap-1">
                                    @foreach ($entries as $form)
                                        <span class="grid h-5 w-5 place-items-center rounded text-[8px] font-bold {{ $form->result === 'W' ? 'bg-[#e6f1e9] text-[#1d7047]' : ($form->result === 'D' ? 'bg-[#f6efdf] text-amber-700' : 'bg-[#f8e7e7] text-rose-600') }}">{{ $form->result }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <p class="text-[10px] text-slate-500">No recent form entries.</p>
                        @endforelse
                    </div>
                </section>

                <section class="surface p-4">
                    <h2 class="font-display text-base font-bold text-slate-100">Recent results</h2>
                    <div class="mt-3 divide-y divide-[#edf0eb]">
                        @forelse ($recentFixtures as $fixture)
                            <div class="flex items-center gap-2 py-2 text-[9px]">
                                <span class="w-11 text-slate-500">{{ $fixture->kickoff_at->format('d M') }}</span>
                                <span class="min-w-0 flex-1 truncate text-slate-400">{{ $fixture->homeTeam->short_name ?: $fixture->homeTeam->name }} · {{ $fixture->awayTeam->short_name ?: $fixture->awayTeam->name }}</span>
                                <span class="font-bold text-slate-200">{{ $fixture->scoreline() }}</span>
                            </div>
                        @empty
                            <p class="py-4 text-center text-[10px] text-slate-500">No recent results.</p>
                        @endforelse
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
