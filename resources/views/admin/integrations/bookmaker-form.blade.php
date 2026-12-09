@extends('layouts.admin')

@section('title', 'Configure '.$bookmaker->name)

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.integrations.bookmakers') }}" class="icon-btn h-8 w-8"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
            <div>
                <h2 class="font-display text-[21px] font-bold text-white">Configure {{ $bookmaker->name }}</h2>
                <p class="text-[11px] text-slate-500">API secrets are encrypted at rest and masked after saving.</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mt-5 rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-xs text-rose-200">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('admin.integrations.bookmakers.update', $bookmaker) }}" class="surface mt-5 p-5 sm:p-6">
            @csrf @method('PATCH')
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="name">Display name</label>
                    <input id="name" name="name" value="{{ old('name', $bookmaker->name) }}" required class="input">
                </div>
                <div>
                    <label class="label" for="slug">Slug</label>
                    <input id="slug" name="slug" value="{{ old('slug', $bookmaker->slug) }}" required class="input font-mono text-xs">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="website_url">Website URL</label>
                    <input id="website_url" name="website_url" value="{{ old('website_url', $bookmaker->website_url) }}" required class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="betting_url">Football betting URL</label>
                    <input id="betting_url" name="betting_url" value="{{ old('betting_url', $bookmaker->betting_url) }}" class="input">
                </div>

                <div class="sm:col-span-2 mt-1 border-t border-white/[0.07] pt-4">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Authorised API</p>
                    <p class="mt-1 text-[10px] text-slate-600">Only fill these if you have partner access. The generic driver posts to <span class="font-mono">api_base_url + booking_path</span>.</p>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="api_base_url">API base URL</label>
                    <input id="api_base_url" name="api_base_url" value="{{ old('api_base_url', $bookmaker->api_base_url) }}" class="input" placeholder="https://partner-api.example.com">
                </div>
                <div>
                    <label class="label" for="api_key">API key <span class="font-normal normal-case tracking-normal text-slate-600">{{ filled($bookmaker->api_key) ? '· stored' : '' }}</span></label>
                    <input id="api_key" name="api_key" type="password" class="input" autocomplete="new-password" placeholder="{{ filled($bookmaker->api_key) ? 'Leave blank to keep current key' : 'Enter API key' }}">
                </div>
                <div>
                    <label class="label" for="api_secret">API secret <span class="font-normal normal-case tracking-normal text-slate-600">{{ filled($bookmaker->api_secret) ? '· stored' : '' }}</span></label>
                    <input id="api_secret" name="api_secret" type="password" class="input" autocomplete="new-password" placeholder="{{ filled($bookmaker->api_secret) ? 'Leave blank to keep current secret' : 'Enter API secret' }}">
                </div>
                <div>
                    <label class="label" for="booking_path">Booking endpoint path</label>
                    <input id="booking_path" name="booking_path" value="{{ old('booking_path', $bookmaker->configuration['booking_path'] ?? '/booking-codes') }}" class="input font-mono text-xs">
                </div>
                <div>
                    <label class="label" for="code_path">Code response path</label>
                    <input id="code_path" name="code_path" value="{{ old('code_path', $bookmaker->configuration['code_path'] ?? 'data.booking_code') }}" class="input font-mono text-xs">
                </div>
            </div>

            <div class="mt-4 rounded-xl border border-white/10 bg-white/[0.02] p-3">
                <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-400">Code lookup (analyzer)</p>
                <p class="mt-1 text-[9px] leading-relaxed text-slate-500">SportyBet and BetKing have built-in slip endpoints. Set a custom URL for Bet9ja or any other book.</p>
                <div class="mt-2 grid gap-3">
                    <div>
                        <label class="label" for="lookup_url">Lookup URL template</label>
                        <input id="lookup_url" name="lookup_url" value="{{ old('lookup_url', $bookmaker->configuration['lookup_url'] ?? '') }}" class="input font-mono text-xs" placeholder="https://partner.example.com/slips/{code}">
                        <p class="mt-1 text-[9px] text-slate-500">Use <span class="font-mono">{code}</span> where the booking code belongs.</p>
                    </div>
                    <div>
                        <label class="label" for="lookup_selections_path">Selections JSON path</label>
                        <input id="lookup_selections_path" name="lookup_selections_path" value="{{ old('lookup_selections_path', $bookmaker->configuration['lookup_selections_path'] ?? 'data.selections') }}" class="input font-mono text-xs" placeholder="data.selections">
                    </div>
                    <div>
                        <label class="label" for="lookup_headers">Extra request headers (JSON)</label>
                        <textarea id="lookup_headers" name="lookup_headers" rows="2" class="textarea font-mono text-[10px]" placeholder='{"Cookie":"session=..."}'>{{ old('lookup_headers', $bookmaker->configuration['lookup_headers'] ?? '') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="mt-4">
                <label class="label" for="manual_instructions">Manual transfer instructions</label>
                <textarea id="manual_instructions" name="manual_instructions" rows="3" class="textarea">{{ old('manual_instructions', $bookmaker->configuration['manual_instructions'] ?? '') }}</textarea>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-5">
                <label class="flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="is_enabled" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500" @checked(old('is_enabled', $bookmaker->is_enabled))> Enabled</label>
                <label class="flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="supports_direct_booking" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500" @checked(old('supports_direct_booking', $bookmaker->supports_direct_booking))> Authorised direct booking</label>
            </div>

            <div class="mt-4 rounded-lg border border-amber-400/15 bg-amber-400/[0.05] p-3 text-[10px] leading-relaxed text-amber-100/80">
                If direct booking is enabled without complete credentials, Betly still falls back to manual transfer. It will never show an unconfirmed code.
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <a href="{{ route('admin.integrations.bookmakers') }}" class="btn-ghost btn-sm">Cancel</a>
                <button type="submit" class="btn-primary btn-sm">Save integration</button>
            </div>
        </form>
    </div>
@endsection
