@extends('layouts.admin')

@section('title', 'Platform settings')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Platform settings</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $settings->count() }} settings. Public values are available to the frontend through the cached settings store.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="mt-5 space-y-4">
        @csrf @method('PATCH')
        @foreach ($settings->groupBy('group') as $group => $rows)
            <div class="surface overflow-hidden">
                <div class="flex items-center justify-between border-b border-white/[0.07] px-5 py-3.5">
                    <div class="flex items-center gap-2">
                        <span class="grid h-7 w-7 place-items-center rounded-lg bg-white/[0.04] text-electric-300"><i data-lucide="settings" class="h-3.5 w-3.5"></i></span>
                        <h3 class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-300">{{ ucfirst(str_replace('_', ' ', $group)) }}</h3>
                    </div>
                    <span class="text-[10px] text-slate-600">{{ $rows->count() }} keys</span>
                </div>
                <div class="divide-y divide-white/[0.05]">
                    @foreach ($rows as $setting)
                        <div class="grid gap-2 px-5 py-3 sm:grid-cols-[0.9fr_1.4fr] sm:items-center">
                            <div>
                                <p class="font-mono text-[11px] text-slate-300">{{ $setting->key }}</p>
                                <p class="text-[10px] text-slate-500">{{ $setting->description ?? 'No description' }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <input name="settings[{{ $setting->key }}]" value="{{ $setting->value }}" class="input h-9 text-xs">
                                @if ($setting->is_public)
                                    <span class="badge shrink-0 border-sky-400/20 bg-sky-400/10 text-sky-300 ring-sky-400/20">Public</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="flex justify-end">
            <button type="submit" class="btn-primary btn-sm">Save all settings</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.settings.store') }}" class="surface mt-5 p-5">
        @csrf
        <h3 class="font-display text-[16px] font-bold text-white">Add a setting</h3>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div><label class="label">Key</label><input name="key" required class="input font-mono text-xs" placeholder="group.key"></div>
            <div><label class="label">Value</label><input name="value" class="input"></div>
            <div><label class="label">Type</label><select name="type" class="select"><option value="string">String</option><option value="integer">Integer</option><option value="boolean">Boolean</option><option value="datetime">Datetime</option></select></div>
            <div><label class="label">Group</label><input name="group" required value="general" class="input"></div>
            <div class="lg:col-span-2"><label class="label">Description</label><input name="description" class="input"></div>
        </div>
        <label class="mt-3 flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="is_public" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500"> Public setting</label>
        <button type="submit" class="btn-secondary btn-sm mt-4">Create setting</button>
    </form>
@endsection
