@extends('layouts.dashboard')

@section('title', 'My betting slips')

@section('dashboard')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Betting slips</h2>
            <p class="mt-1 text-xs text-slate-500">Every slip you created while signed in. Codes appear only when a bookmaker confirms them.</p>
        </div>
        <a href="{{ route('builder.index') }}" class="btn-primary btn-sm"><i data-lucide="plus" class="h-3.5 w-3.5"></i> New slip</a>
    </div>

    @if ($slips->isNotEmpty())
        <div class="mt-5 space-y-3">
            @foreach ($slips as $slip)
                <a href="{{ route('slips.show', $slip->share_token) }}" class="surface surface-hover flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        @if ($slip->bookmaker?->logo_url)
                            <img src="{{ $slip->bookmaker->logo_url }}" alt="{{ $slip->bookmaker->name }}" class="h-6 w-auto">
                        @else
                            <span class="grid h-9 w-9 place-items-center rounded-lg bg-white/[0.04] text-slate-400"><i data-lucide="wallet" class="h-4 w-4"></i></span>
                        @endif
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-white">{{ $slip->bookmaker?->name ?? 'Bookmaker' }} · {{ $slip->selections_count }} selections</p>
                            <p class="text-[10px] text-slate-500">Created {{ $slip->created_at->format('d M Y, H:i') }} @if($slip->total_odds) · Odds {{ number_format((float) $slip->total_odds, 2) }} @endif</p>
                        </div>
                    </div>
                    <div class="flex items-center justify-between gap-3 sm:justify-end">
                        @if ($slip->hasConfirmedCode())
                            <span class="font-mono text-xs font-bold tracking-wider text-electric-300">{{ $slip->code }}</span>
                        @else
                            <span class="text-[10px] text-slate-500">No confirmed code</span>
                        @endif
                        <span class="badge {{ $slip->status->badgeClasses() }}">{{ $slip->status->label() }}</span>
                        <i data-lucide="chevron-right" class="h-4 w-4 text-slate-600"></i>
                    </div>
                </a>
            @endforeach
        </div>
        <div class="mt-4">{{ $slips->links() }}</div>
    @else
        <x-empty-state class="mt-5" icon="file-text" title="No betting slips yet" description="Select predictions in the builder to create a SportyBet, Bet9ja or BetKing-ready slip." action-label="Open prediction builder" :action-url="route('builder.index')" />
    @endif
@endsection
