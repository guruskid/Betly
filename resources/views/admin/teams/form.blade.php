@extends('layouts.admin')

@section('title', $team->exists ? 'Edit team' : 'Add team')

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.teams.index') }}" class="icon-btn h-8 w-8"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
            <div>
                <h2 class="font-display text-[21px] font-bold text-white">{{ $team->exists ? 'Edit team' : 'Add team' }}</h2>
                <p class="text-[11px] text-slate-500">Team metadata is used for display and provider matching.</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mt-5 rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-xs text-rose-200">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $team->exists ? route('admin.teams.update', $team) : route('admin.teams.store') }}" class="surface mt-5 p-5 sm:p-6">
            @csrf
            @if ($team->exists) @method('PATCH') @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="name">Team name</label>
                    <input id="name" name="name" value="{{ old('name', $team->name) }}" required class="input">
                </div>
                <div>
                    <label class="label" for="short_name">Short name</label>
                    <input id="short_name" name="short_name" value="{{ old('short_name', $team->short_name) }}" class="input">
                </div>
                <div>
                    <label class="label" for="country">Country</label>
                    <input id="country" name="country" value="{{ old('country', $team->country) }}" class="input">
                </div>
                <div>
                    <label class="label" for="founded">Founded</label>
                    <input id="founded" name="founded" type="number" value="{{ old('founded', $team->founded) }}" class="input">
                </div>
                <div>
                    <label class="label" for="venue">Venue</label>
                    <input id="venue" name="venue" value="{{ old('venue', $team->venue) }}" class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="logo_url">Logo URL</label>
                    <input id="logo_url" name="logo_url" value="{{ old('logo_url', $team->logo_url) }}" class="input" placeholder="/images/teams/example.svg or https://…">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="provider_id">Provider ID <span class="font-normal normal-case tracking-normal text-slate-600">optional</span></label>
                    <input id="provider_id" name="provider_id" value="{{ old('provider_id', $team->provider_id) }}" class="input">
                </div>
            </div>
            <label class="mt-4 flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500" @checked(old('is_active', $team->is_active ?? true))> Active team</label>
            <div class="mt-6 flex justify-end gap-2">
                <a href="{{ route('admin.teams.index') }}" class="btn-ghost btn-sm">Cancel</a>
                <button type="submit" class="btn-primary btn-sm">{{ $team->exists ? 'Save team' : 'Create team' }}</button>
            </div>
        </form>
    </div>
@endsection
