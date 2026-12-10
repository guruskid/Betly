@extends('layouts.admin')

@section('title', 'Bookmaker integrations')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Bookmaker integrations</h2>
            <p class="mt-1 text-xs text-slate-500">BetKing and SportyBet create codes through their public guest flows; partner API keys remain optional. Codes are displayed only after bookmaker confirmation.</p>
        </div>
        <a href="{{ route('bookmakers.index') }}" class="btn-secondary btn-sm"><i data-lucide="external-link" class="h-3.5 w-3.5"></i> View public page</a>
    </div>

    <div class="mt-5 grid gap-4 md:grid-cols-2">
        @foreach ($integrations as $bookmaker)
            <div class="surface p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        @if ($bookmaker->logo_url)
                            <img src="{{ $bookmaker->logo_url }}" alt="{{ $bookmaker->name }}" class="h-7 w-auto">
                        @else
                            <span class="grid h-9 w-9 place-items-center rounded-lg bg-white/[0.04] text-slate-300"><i data-lucide="wallet" class="h-4 w-4"></i></span>
                        @endif
                        <div>
                            <p class="font-display text-[16px] font-bold text-white">{{ $bookmaker->name }}</p>
                            <p class="text-[10px] text-slate-500">{{ $bookmaker->slug }} · driver {{ $bookmaker->driver }}</p>
                        </div>
                    </div>
                    @php($direct = app(\App\Services\Bookmakers\BookmakerManager::class)->driver($bookmaker)->supportsDirectBooking($bookmaker))
                    <span class="badge {{ $direct ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20' }}">{{ $direct ? 'Guest code ready' : 'Manual only' }}</span>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2 text-[10px]">
                    <div class="rounded-lg border border-white/[0.06] bg-white/[0.025] p-2.5">
                        <p class="text-slate-500">Enabled</p>
                        <p class="mt-0.5 font-semibold text-white">{{ $bookmaker->is_enabled ? 'Yes' : 'No' }}</p>
                    </div>
                    <div class="rounded-lg border border-white/[0.06] bg-white/[0.025] p-2.5">
                        <p class="text-slate-500">Booking support</p>
                        <p class="mt-0.5 font-semibold text-white">{{ $direct ? 'Enabled (guest)' : ($bookmaker->supports_direct_booking ? 'Partner API declared' : 'Manual') }}</p>
                    </div>
                    <div class="rounded-lg border border-white/[0.06] bg-white/[0.025] p-2.5">
                        <p class="text-slate-500">API key</p>
                        <p class="mt-0.5 font-semibold text-white">{{ filled($bookmaker->api_key) ? 'Stored (encrypted)' : 'Missing' }}</p>
                    </div>
                    <div class="rounded-lg border border-white/[0.06] bg-white/[0.025] p-2.5">
                        <p class="text-slate-500">Last validation</p>
                        <p class="mt-0.5 font-semibold text-white">{{ $bookmaker->last_test_status ? ucfirst(str_replace('_', ' ', $bookmaker->last_test_status)) : 'Never' }}</p>
                    </div>
                </div>

                <div class="mt-4 flex gap-2">
                    <a href="{{ route('admin.integrations.bookmakers.edit', $bookmaker) }}" class="btn-primary btn-sm flex-1"><i data-lucide="pencil" class="h-3.5 w-3.5"></i> Configure</a>
                    <form method="POST" action="{{ route('admin.integrations.bookmakers.validate', $bookmaker) }}">@csrf<button class="btn-secondary btn-sm">Validate</button></form>
                </div>
            </div>
        @endforeach
    </div>

    <div class="surface mt-5 border-amber-400/15 bg-amber-400/[0.04] p-5">
        <div class="flex items-start gap-3">
            <i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0 text-amber-300"></i>
            <div>
                <p class="text-xs font-semibold text-amber-200">Authorised access is required</p>
                <p class="mt-1 text-[11px] leading-relaxed text-slate-400">Bet9ja, BetKing and SportyBet create real guest booking codes through their public flows. Betly verifies every returned code before displaying it, and falls back to a manual transfer list when a selection is not listed. Nothing is fabricated.</p>
            </div>
        </div>
    </div>
@endsection
