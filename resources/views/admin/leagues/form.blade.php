@extends('layouts.admin')

@section('title', $league->exists ? 'Edit league' : 'Add league')

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.leagues.index') }}" class="icon-btn h-8 w-8"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
            <div>
                <h2 class="font-display text-[21px] font-bold text-white">{{ $league->exists ? 'Edit league' : 'Add league' }}</h2>
                <p class="text-[11px] text-slate-500">{{ $league->exists ? 'Update competition metadata.' : 'Create a competition manually or map a provider id.' }}</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mt-5 rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-xs text-rose-200">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $league->exists ? route('admin.leagues.update', $league) : route('admin.leagues.store') }}" class="surface mt-5 p-5 sm:p-6">
            @csrf
            @if ($league->exists) @method('PATCH') @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="name">League name</label>
                    <input id="name" name="name" value="{{ old('name', $league->name) }}" required class="input">
                </div>
                <div>
                    <label class="label" for="short_name">Short name</label>
                    <input id="short_name" name="short_name" value="{{ old('short_name', $league->short_name) }}" class="input">
                </div>
                <div>
                    <label class="label" for="country">Country</label>
                    <input id="country" name="country" value="{{ old('country', $league->country) }}" class="input">
                </div>
                <div>
                    <label class="label" for="sport">Sport</label>
                    <select id="sport" name="sport" class="select">
                        @foreach (($sports ?? ['football' => 'Football']) as $key => $label)
                            <option value="{{ $key }}" @selected(old('sport', $league->sport ?? 'football') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="season">Season</label>
                    <input id="season" name="season" type="number" value="{{ old('season', $league->season ?? config('football.season')) }}" class="input">
                </div>
                <div>
                    <label class="label" for="priority">Display priority</label>
                    <input id="priority" name="priority" type="number" min="1" max="99" value="{{ old('priority', $league->priority ?? 10) }}" class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="logo_url">Logo URL</label>
                    <input id="logo_url" name="logo_url" value="{{ old('logo_url', $league->logo_url) }}" class="input" placeholder="/images/leagues/example.svg">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="provider_id">Provider ID <span class="font-normal normal-case tracking-normal text-slate-600">optional</span></label>
                    <input id="provider_id" name="provider_id" value="{{ old('provider_id', $league->provider_id) }}" class="input" placeholder="e.g. 39">
                </div>
            </div>
            <label class="mt-4 flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500" @checked(old('is_active', $league->is_active ?? true))> Active league</label>
            <div class="mt-6 flex justify-end gap-2">
                <a href="{{ route('admin.leagues.index') }}" class="btn-ghost btn-sm">Cancel</a>
                <button type="submit" class="btn-primary btn-sm">{{ $league->exists ? 'Save league' : 'Create league' }}</button>
            </div>
        </form>
    </div>
@endsection
