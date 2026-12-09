@extends('layouts.admin')

@section('title', $fixture->exists ? 'Edit fixture' : 'Add fixture')

@php
    $statusValue = old('status', $fixture->status instanceof \App\Enums\FixtureStatus ? $fixture->status->value : ($fixture->status ?? 'scheduled'));
    $kickoffValue = old('kickoff_at', $fixture->kickoff_at?->format('Y-m-d\TH:i'));
@endphp

@section('content')
    <div class="mx-auto max-w-4xl">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.fixtures.index') }}" class="icon-btn h-8 w-8"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
            <div>
                <h2 class="font-display text-[21px] font-bold text-white">{{ $fixture->exists ? 'Edit fixture' : 'Add fixture' }}</h2>
                <p class="text-[11px] text-slate-500">Provider-synced fixtures can still be corrected manually for verified results.</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mt-5 rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-xs text-rose-200">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $fixture->exists ? route('admin.fixtures.update', $fixture) : route('admin.fixtures.store') }}" class="surface mt-5 p-5 sm:p-6">
            @csrf
            @if ($fixture->exists) @method('PATCH') @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="league_id">League</label>
                    <select id="league_id" name="league_id" class="select" required>
                        <option value="">Select league</option>
                        @foreach ($leagues as $league)
                            <option value="{{ $league->id }}" @selected((int) old('league_id', $fixture->league_id) === $league->id)>{{ $league->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="home_team_id">Home team</label>
                    <select id="home_team_id" name="home_team_id" class="select" required>
                        <option value="">Select team</option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}" @selected((int) old('home_team_id', $fixture->home_team_id) === $team->id)>{{ $team->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="away_team_id">Away team</label>
                    <select id="away_team_id" name="away_team_id" class="select" required>
                        <option value="">Select team</option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}" @selected((int) old('away_team_id', $fixture->away_team_id) === $team->id)>{{ $team->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="kickoff_at">Kick-off</label>
                    <input id="kickoff_at" name="kickoff_at" type="datetime-local" value="{{ $kickoffValue }}" required class="input">
                </div>
                <div>
                    <label class="label" for="status">Status</label>
                    <select id="status" name="status" class="select">
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected($statusValue === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2 grid grid-cols-2 gap-4 rounded-xl border border-white/[0.06] bg-white/[0.02] p-4 sm:grid-cols-4">
                    <div>
                        <label class="label" for="home_score">Home goals</label>
                        <input id="home_score" name="home_score" type="number" min="0" max="99" value="{{ old('home_score', $fixture->home_score) }}" class="input">
                    </div>
                    <div>
                        <label class="label" for="away_score">Away goals</label>
                        <input id="away_score" name="away_score" type="number" min="0" max="99" value="{{ old('away_score', $fixture->away_score) }}" class="input">
                    </div>
                    <div>
                        <label class="label" for="ht_home_score">HT home</label>
                        <input id="ht_home_score" name="ht_home_score" type="number" min="0" max="99" value="{{ old('ht_home_score', $fixture->ht_home_score) }}" class="input">
                    </div>
                    <div>
                        <label class="label" for="ht_away_score">HT away</label>
                        <input id="ht_away_score" name="ht_away_score" type="number" min="0" max="99" value="{{ old('ht_away_score', $fixture->ht_away_score) }}" class="input">
                    </div>
                </div>
                <div>
                    <label class="label" for="venue">Venue</label>
                    <input id="venue" name="venue" value="{{ old('venue', $fixture->venue) }}" class="input">
                </div>
                <div>
                    <label class="label" for="round">Round</label>
                    <input id="round" name="round" value="{{ old('round', $fixture->round) }}" class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="provider_id">Provider ID <span class="font-normal normal-case tracking-normal text-slate-600">optional</span></label>
                    <input id="provider_id" name="provider_id" value="{{ old('provider_id', $fixture->provider_id) }}" class="input">
                </div>
            </div>

            <label class="mt-4 flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="is_featured" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500" @checked(old('is_featured', $fixture->is_featured))> Feature on the home page</label>

            <div class="mt-6 flex justify-end gap-2">
                <a href="{{ route('admin.fixtures.index') }}" class="btn-ghost btn-sm">Cancel</a>
                <button type="submit" class="btn-primary btn-sm">{{ $fixture->exists ? 'Save fixture' : 'Create fixture' }}</button>
            </div>
        </form>
    </div>
@endsection
