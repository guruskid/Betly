@extends('layouts.admin')
@section('title', $announcement->exists ? 'Edit announcement' : 'New announcement')
@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.announcements.index') }}" class="icon-btn h-8 w-8"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
            <h2 class="font-display text-xl font-bold text-slate-100">{{ $announcement->exists ? 'Edit announcement' : 'New announcement' }}</h2>
        </div>

        @if ($errors->any())
            <div class="mt-4 rounded-lg border border-[#e3c6c6] bg-[#fbf4f4] px-4 py-3 text-xs text-rose-300">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $announcement->exists ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}" class="surface mt-4 grid gap-3 p-5 sm:grid-cols-2">
            @csrf
            @if ($announcement->exists()) @method('PATCH') @endif

            <div class="sm:col-span-2"><label class="label">Title</label><input name="title" value="{{ old('title', $announcement->title) }}" required maxlength="120" class="input"></div>
            <div class="sm:col-span-2"><label class="label">Message</label><textarea name="message" rows="4" required maxlength="2000" class="input">{{ old('message', $announcement->message) }}</textarea></div>
            <div><label class="label">Level</label><select name="level" class="select">@foreach (['info' => 'Info', 'success' => 'Success', 'warning' => 'Warning', 'error' => 'Error'] as $value => $label)<option value="{{ $value }}" @selected(old('level', $announcement->level ?? 'info') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="label">Audience</label><select name="audience" class="select">@foreach (['all' => 'Everyone', 'free' => 'Free users', 'pro' => 'Pro users'] as $value => $label)<option value="{{ $value }}" @selected(old('audience', $announcement->audience ?? 'all') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="label">Action label (optional)</label><input name="action_label" value="{{ old('action_label', $announcement->action_label) }}" maxlength="80" placeholder="View plans" class="input"></div>
            <div><label class="label">Action URL (optional)</label><input name="action_url" value="{{ old('action_url', $announcement->action_url) }}" maxlength="500" placeholder="{{ url('/pricing') }}" class="input"></div>
            <div><label class="label">Starts at (optional)</label><input name="starts_at" type="datetime-local" value="{{ old('starts_at', $announcement->starts_at?->format('Y-m-d\TH:i')) }}" class="input"></div>
            <div><label class="label">Ends at (optional)</label><input name="ends_at" type="datetime-local" value="{{ old('ends_at', $announcement->ends_at?->format('Y-m-d\TH:i')) }}" class="input"></div>
            <div class="sm:col-span-2 flex flex-wrap gap-4 border-t border-[#e8ece7] pt-3">
                <label class="flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-[#d9ded7] text-[#1f7a4d]" @checked(old('is_active', $announcement->is_active ?? true))> Active</label>
            </div>
            <div class="sm:col-span-2 flex justify-end"><button class="btn-primary btn-sm">Save announcement</button></div>
        </form>
    </div>
@endsection
