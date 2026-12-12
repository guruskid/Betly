@extends('layouts.admin')

@section('title', 'Football data provider')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Football data provider</h2>
            <p class="mt-1 text-xs text-slate-500">Fixtures, live scores, results and standings are synced through a modular provider contract. Match statistics and odds appear only when the active provider publishes them.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.integrations.football.test') }}">@csrf<button class="btn-secondary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="activity" class="h-3.5 w-3.5"></i> Test connection</button></form>
            <form method="POST" action="{{ route('admin.integrations.football.sync') }}">@csrf<button class="btn-primary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i> Sync now</button></form>
        </div>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-[0.9fr_1.1fr]">
        <div class="space-y-5">
            <div class="surface p-5">
                <div class="flex items-center justify-between">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Integration status</p>
                    <span class="badge {{ $configured ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20' }}">{{ $configured ? 'Credentials found' : 'Demo mode' }}</span>
                </div>
                <div class="mt-4 space-y-2 text-[11px]">
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Provider</span><span class="font-mono text-slate-300">{{ $provider }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Base URL</span><span class="truncate font-mono text-slate-300">{{ $baseUrl }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Active mode</span><span class="text-slate-300">{{ ucfirst($mode) }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">API key</span><span class="text-slate-300">{{ $configured ? 'Configured via environment' : 'Not configured' }}</span></div>
                </div>

                <div class="mt-4 rounded-xl border border-white/[0.06] bg-ink-900/60 p-3.5">
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Credentials</p>
                    <p class="mt-1.5 text-[11px] leading-relaxed text-slate-400">Football provider keys stay in <span class="font-mono text-slate-300">.env</span> for security. Set <span class="font-mono text-electric-300">{{ $credentialEnv }}</span> and clear the config cache. Bookmaker credentials are managed below and encrypted at rest.</p>
                </div>

                @if (! $configured)
                    <p class="mt-3 rounded-lg border border-amber-400/15 bg-amber-400/[0.05] p-2.5 text-[10px] leading-relaxed text-amber-100/80">Demo mode is active. The sample dataset is transparently labelled and used only for local evaluation. No runtime fixture values are hardcoded.</p>
                @endif
            </div>

            <form method="POST" action="{{ route('admin.integrations.football.update') }}" class="surface p-5">
                @csrf @method('PATCH')
                <h3 class="font-display text-[16px] font-bold text-white">Sync settings</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="data_mode">Data mode</label>
                        <select id="data_mode" name="data_mode" class="select">
                            <option value="live" @selected($settings['data_mode'] === 'live')>Live provider</option>
                            <option value="demo" @selected($settings['data_mode'] === 'demo')>Demo dataset</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="refresh_minutes">Refresh interval (minutes)</label>
                        <input id="refresh_minutes" name="refresh_minutes" type="number" min="5" max="1440" value="{{ $settings['refresh_minutes'] }}" class="input">
                    </div>
                </div>
                <button type="submit" class="btn-primary btn-sm mt-4">Save integration settings</button>
            </form>

            <div class="surface p-5">
                <div class="flex items-center justify-between">
                    <h3 class="font-display text-[16px] font-bold text-white">SportAPI enrichment</h3>
                    <span class="badge {{ $sportApiConfigured ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20' }}">{{ $sportApiConfigured ? 'Configured' : 'Not configured' }}</span>
                </div>
                <p class="mt-1 text-[11px] leading-relaxed text-slate-400">Confirmed starting XIs and detailed match statistics. SportAPI never creates fixtures; it only enriches matches already supplied by the live provider.</p>
                <div class="mt-3 space-y-2 text-[11px]">
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Fixtures with lineups</span><span class="text-slate-300">{{ number_format($sportApiFixtures) }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Lineup rows</span><span class="text-slate-300">{{ number_format($sportApiLineupRows) }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Last sync</span><span class="text-slate-300">{{ $sportApiLastSync ? \Illuminate\Support\Carbon::parse($sportApiLastSync)->format('d M Y, H:i') : 'Never' }}</span></div>
                </div>
                @if (! $sportApiConfigured)
                    <p class="mt-3 rounded-lg border border-amber-400/15 bg-amber-400/[0.05] p-2.5 text-[10px] leading-relaxed text-amber-100/80">Set <span class="font-mono">SPORTAPI_KEY</span> in .env to activate lineups and detailed statistics.</p>
                @endif
                <form method="POST" action="{{ route('admin.integrations.football.sportapi-sync') }}" class="mt-4">@csrf<button class="btn-secondary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="users" class="h-3.5 w-3.5"></i> Sync lineups &amp; stats</button></form>
            </div>

            <div class="surface p-5">
                <div class="flex items-center justify-between">
                    <h3 class="font-display text-[16px] font-bold text-white">API-Football supplement</h3>
                    <span class="badge {{ $apiFootballConfigured ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20' }}">{{ $apiFootballConfigured ? 'Configured' : 'Not configured' }}</span>
                </div>
                <p class="mt-1 text-[11px] leading-relaxed text-slate-400">Runs alongside {{ $provider }}. It fills competitions the primary feed does not publish and supplies historical results for model training without duplicating existing fixtures.</p>
                <div class="mt-3 space-y-2 text-[11px]">
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Supplement competitions</span><span class="text-slate-300">{{ $apiFootballLeagues }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Supplement fixtures</span><span class="text-slate-300">{{ number_format($apiFootballFixtures) }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Last sync</span><span class="text-slate-300">{{ $apiFootballLastSync ? \Illuminate\Support\Carbon::parse($apiFootballLastSync)->format('d M Y, H:i') : 'Never' }}</span></div>
                </div>
                @if (! $apiFootballConfigured)
                    <p class="mt-3 rounded-lg border border-amber-400/15 bg-amber-400/[0.05] p-2.5 text-[10px] leading-relaxed text-amber-100/80">Set <span class="font-mono">API_FOOTBALL_KEY</span> in .env to activate the supplement feed.</p>
                @endif
                <form method="POST" action="{{ route('admin.integrations.football.api-football-sync') }}" class="mt-4">@csrf<button class="btn-secondary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="plus-circle" class="h-3.5 w-3.5"></i> Sync supplement</button></form>
            </div>
        </div>

        <div class="surface overflow-hidden">
            <div class="flex items-center justify-between border-b border-white/[0.07] p-5">
                <div>
                    <h3 class="font-display text-[16px] font-bold text-white">Recent provider calls</h3>
                    <p class="mt-0.5 text-[10px] text-slate-500">Every API request is logged with duration and status.</p>
                </div>
                <a href="{{ route('admin.logs.index') }}" class="text-[11px] font-semibold text-electric-300">All logs</a>
            </div>
            <div class="divide-y divide-white/[0.05]">
                @forelse ($logs as $log)
                    <div class="px-5 py-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate font-mono text-[11px] text-slate-300">{{ $log->endpoint }}</p>
                            <span class="badge {{ $log->success ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-rose-400/20 bg-rose-400/10 text-rose-300 ring-rose-400/20' }}">{{ $log->status_code ?? 'ERR' }}</span>
                        </div>
                        <p class="mt-1 text-[10px] text-slate-500">{{ $log->created_at?->format('d M Y, H:i:s') }} · {{ $log->duration_ms }}ms · {{ $log->method }}</p>
                        @if ($log->error)
                            <p class="mt-1 line-clamp-2 text-[10px] text-rose-300/80">{{ $log->error }}</p>
                        @endif
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-xs text-slate-500">No provider calls yet. Configure credentials and run a sync.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="surface mt-5 p-5">
        <h3 class="font-display text-[16px] font-bold text-white">Automation</h3>
        <div class="mt-3 grid gap-3 sm:grid-cols-3">
            @foreach ([
                ['label' => 'Sync football data', 'value' => 'Every 15 minutes', 'icon' => 'refresh-cw'],
                ['label' => 'Generate predictions', 'value' => 'Every 30 minutes', 'icon' => 'sparkles'],
                ['label' => 'Settle results', 'value' => 'Every 10 minutes', 'icon' => 'circle-check'],
            ] as $job)
                <div class="rounded-xl border border-white/[0.06] bg-white/[0.025] p-4">
                    <i data-lucide="{{ $job['icon'] }}" class="h-4 w-4 text-electric-300"></i>
                    <p class="mt-2 text-xs font-semibold text-white">{{ $job['label'] }}</p>
                    <p class="mt-0.5 text-[10px] text-slate-500">{{ $job['value'] }}</p>
                </div>
            @endforeach
        </div>
        <p class="mt-3 text-[10px] text-slate-500">Run <span class="font-mono text-slate-300">php artisan schedule:work</span> and a queue worker in development.</p>
    </div>
@endsection
