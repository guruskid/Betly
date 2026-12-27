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
                <div class="surface flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                    <a href="{{ route('slips.show', $slip->share_token) }}" class="flex min-w-0 flex-1 items-center gap-3">
                        @if ($slip->bookmaker?->logo_url)
                            <img src="{{ $slip->bookmaker->logo_url }}" alt="{{ $slip->bookmaker->name }}" class="h-6 w-auto">
                        @else
                            <span class="grid h-9 w-9 place-items-center rounded-lg bg-white/[0.04] text-slate-400"><i data-lucide="wallet" class="h-4 w-4"></i></span>
                        @endif
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-white">
                                {{ $slip->bookmaker?->name ?? 'Bookmaker' }} · {{ $slip->selections_count }} selections
                                @if ($slip->isKept())
                                    <span class="badge border-electric-400/20 bg-electric-400/10 text-[8px] text-electric-300">Kept</span>
                                @endif
                            </p>
                            <p class="text-[10px] text-slate-500">Created {{ $slip->created_at->format('d M Y, H:i') }} @if($slip->total_odds) · Odds {{ number_format((float) $slip->total_odds, 2) }} @endif</p>
                            @php
                                $wonLegs = $slip->selections->filter(fn ($selection) => $selection->prediction?->result?->status?->value === 'won')->count();
                                $settledLegs = $slip->selections->filter(fn ($selection) => in_array($selection->prediction?->result?->status?->value, ['won', 'lost', 'void'], true))->count();
                            @endphp
                            <p class="mt-0.5 text-[9px] text-slate-500">{{ $wonLegs }} won / {{ $settledLegs }} settled legs</p>
                        </div>
                    </a>
                    <div class="flex flex-wrap items-center justify-between gap-2 sm:justify-end">
                        @if ($slip->hasConfirmedCode())
                            <span class="font-mono text-xs font-bold tracking-wider text-electric-300">{{ $slip->code }}</span>
                        @else
                            <span class="text-[10px] text-slate-500">No confirmed code</span>
                        @endif
                        <span class="badge {{ $slip->status->badgeClasses() }}">{{ $slip->status->label() }}</span>
                        <a href="{{ route('slips.show', $slip->share_token) }}" class="btn-secondary btn-sm" title="View slip and match results"><i data-lucide="eye" class="h-3.5 w-3.5"></i> View</a>
                        @unless ($slip->isKept())
                            <form method="POST" action="{{ route('slips.keep', $slip->share_token) }}">
                                @csrf
                                <button type="submit" class="btn-ghost btn-sm" title="Keep this slip"><i data-lucide="bookmark" class="h-3.5 w-3.5"></i> Keep</button>
                            </form>
                        @endunless
                        <form method="POST" action="{{ route('slips.destroy', $slip->share_token) }}" onsubmit="return confirm('Delete this slip permanently? This cannot be undone.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="grid h-8 w-8 place-items-center rounded-lg border border-white/10 text-slate-500 transition hover:border-rose-400/30 hover:text-rose-300" title="Delete slip" aria-label="Delete slip #{{ $slip->id }}">
                                <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-4">{{ $slips->links() }}</div>
    @else
        <x-empty-state class="mt-5" icon="file-text" title="No betting slips yet" description="Select predictions in the builder to create a SportyBet, Bet9ja or BetKing-ready slip." action-label="Open prediction builder" :action-url="route('builder.index')" />
    @endif
@endsection
