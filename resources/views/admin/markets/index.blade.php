@extends('layouts.admin')

@section('title', 'Prediction markets')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Prediction markets</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $markets->count() }} markets configured. Disabled markets are hidden from the engine output.</p>
        </div>
        <span class="badge border-white/10 bg-white/[0.04] text-slate-400 ring-white/10">Probability board</span>
    </div>

    <div class="mt-5 space-y-3">
        @foreach ($markets as $market)
            <details class="surface group overflow-hidden">
                <summary class="flex cursor-pointer list-none items-center gap-3 p-4">
                    <span class="grid h-9 w-9 place-items-center rounded-lg bg-white/[0.04] text-electric-300"><i data-lucide="{{ \App\Support\MarketUi::icon($market->code) }}" class="h-4 w-4"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-white">{{ $market->name }}</p>
                        <p class="truncate text-[10px] text-slate-500">{{ $market->code }} · {{ $market->category }} · {{ number_format($market->predictions_count) }} rows</p>
                    </div>
                    <span class="badge {{ $market->is_active ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-white/10 bg-white/[0.04] text-slate-400 ring-white/10' }}">{{ $market->is_active ? 'Active' : 'Disabled' }}</span>
                    <i data-lucide="chevron-down" class="h-4 w-4 text-slate-500 transition group-open:rotate-180"></i>
                </summary>
                <form method="POST" action="{{ route('admin.markets.update', $market) }}" class="border-t border-white/[0.07] p-4">
                    @csrf @method('PATCH')
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="label">Name</label>
                            <input name="name" value="{{ $market->name }}" required class="input">
                        </div>
                        <div>
                            <label class="label">Code</label>
                            <input name="code" value="{{ $market->code }}" required class="input font-mono text-xs">
                        </div>
                        <div>
                            <label class="label">Category</label>
                            <input name="category" value="{{ $market->category }}" required class="input">
                        </div>
                        <div>
                            <label class="label">Sort order</label>
                            <input name="sort_order" type="number" value="{{ $market->sort_order }}" class="input">
                        </div>
                        <div class="sm:col-span-2 lg:col-span-4">
                            <label class="label">Description</label>
                            <input name="description" value="{{ $market->description }}" class="input">
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-4">
                        <label class="flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500" @checked($market->is_active)> Active</label>
                        <label class="flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="supports_direct_booking" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500" @checked($market->supports_direct_booking)> Bookmaker-compatible</label>
                        <button type="submit" class="btn-primary btn-sm ml-auto">Save market</button>
                    </div>
                </form>
            </details>
        @endforeach
    </div>
@endsection
