@extends('layouts.admin')

@section('title', 'Model monitoring')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Model monitoring</h2>
            <p class="mt-1 text-xs text-slate-500">Live accuracy, Log Loss, Brier score, calibration, feature drift, data drift and degradation across every production model.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.intelligence.index') }}" class="btn-secondary btn-sm"><i data-lucide="arrow-left" class="h-3.5 w-3.5"></i> Model intelligence</a>
            <form method="POST" action="{{ route('admin.intelligence.sync') }}">@csrf<button class="btn-primary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i> Refresh monitoring</button></form>
        </div>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
        @foreach ([
            ['label' => 'Registered models', 'value' => $overview['total_models']],
            ['label' => 'Production', 'value' => $overview['production_models']],
            ['label' => 'Champions', 'value' => $overview['champion_models']],
            ['label' => 'Challengers', 'value' => $overview['challenger_models']],
            ['label' => 'Training', 'value' => $overview['models_training']],
            ['label' => 'Failed', 'value' => $overview['failed_models']],
        ] as $card)
            <div class="surface p-4">
                <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ $card['label'] }}</p>
                <p class="mt-2 font-display text-2xl font-bold text-white">{{ number_format((int) $card['value']) }}</p>
            </div>
        @endforeach
    </div>

    <section class="mt-6 space-y-4">
        @forelse ($monitoring as $entry)
            @php
                $live = $entry->live_metrics ?? [];
                $degradation = $entry->degradation ?? [];
                $drift = $entry->feature_drift ?? [];
                $payload = $entry->payload ?? [];
            @endphp
            <div class="surface p-5 sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="font-display text-base font-bold text-white">{{ ucfirst(str_replace('_', ' ', (string) $entry->sport)) }} · {{ $entry->market }}</p>
                        <p class="mt-1 font-mono text-[10px] text-slate-500">{{ $entry->model_id }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <span class="badge {{ ($degradation['degraded'] ?? false) ? 'bg-rose-500/15 text-rose-300 ring-rose-400/25' : (($degradation['status'] ?? '') === 'watch' ? 'bg-amber-500/15 text-amber-300 ring-amber-400/25' : 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30') }}">Degradation: {{ ucfirst(str_replace('_', ' ', (string) ($degradation['status'] ?? 'unavailable'))) }}</span>
                        <span class="badge {{ ($drift['status'] ?? 'unavailable') === 'drift_detected' ? 'bg-rose-500/15 text-rose-300 ring-rose-400/25' : (($drift['status'] ?? '') === 'watch' ? 'bg-amber-500/15 text-amber-300 ring-amber-400/25' : 'bg-slate-500/15 text-slate-300 ring-slate-400/20') }}">Drift: {{ ucfirst(str_replace('_', ' ', (string) ($drift['status'] ?? 'unavailable'))) }}</span>
                    </div>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-3">
                        <p class="text-[10px] uppercase tracking-wider text-slate-500">Live samples</p>
                        <p class="mt-1 font-mono text-lg font-bold text-white">{{ number_format((int) ($live['samples'] ?? 0)) }}</p>
                    </div>
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-3">
                        <p class="text-[10px] uppercase tracking-wider text-slate-500">Live accuracy</p>
                        <p class="mt-1 font-mono text-lg font-bold text-white">{{ isset($live['accuracy']) && $live['accuracy'] !== null ? number_format((float) $live['accuracy'] * 100, 1).'%' : '—' }}</p>
                    </div>
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-3">
                        <p class="text-[10px] uppercase tracking-wider text-slate-500">Log Loss / Brier</p>
                        <p class="mt-1 font-mono text-sm font-semibold text-white">{{ $live['log_loss'] ?? '—' }} / {{ $live['brier_score'] ?? '—' }}</p>
                    </div>
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-3">
                        <p class="text-[10px] uppercase tracking-wider text-slate-500">Calibration (ECE)</p>
                        <p class="mt-1 font-mono text-sm font-semibold text-white">{{ $live['calibration_error'] ?? ($entry->calibration_metrics['ece_after'] ?? '—') }}</p>
                    </div>
                </div>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-4 text-[11px]">
                        <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Validation baseline</p>
                        <div class="mt-2 space-y-1 font-mono text-[10px] text-slate-400">
                            @foreach (($payload['validation_metrics'] ?? []) as $key => $value)
                                @if (is_scalar($value) && ! is_bool($value))
                                    <p class="flex justify-between gap-3"><span class="text-slate-600">{{ $key }}</span><span>{{ is_numeric($value) ? number_format((float) $value, 4) : $value }}</span></p>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-4 text-[11px]">
                        <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Drift &amp; degradation detail</p>
                        <p class="mt-2 font-mono text-[10px] text-slate-400">Observations: {{ $drift['sample_size'] ?? 0 }} · Max PSI: {{ $drift['max_psi'] ?? '—' }} · Max z-shift: {{ $drift['max_z_shift'] ?? '—' }}</p>
                        @if (! empty($drift['features']))
                            <div class="mt-2 space-y-1">
                                @foreach ((array) $drift['features'] as $feature)
                                    <p class="font-mono text-[10px] text-slate-500">{{ $feature['feature'] ?? '—' }} · PSI {{ $feature['psi'] ?? '—' }} · z {{ $feature['z_shift'] ?? '—' }} <span class="{{ ($feature['severity'] ?? '') === 'high' ? 'text-rose-300' : 'text-amber-300' }}">{{ $feature['severity'] ?? '' }}</span></p>
                                @endforeach
                            </div>
                        @endif
                        @if (! empty($degradation['reasons']))
                            <ul class="mt-2 list-disc space-y-1 pl-4 text-[10px] text-amber-200/80">
                                @foreach ((array) $degradation['reasons'] as $reason)
                                    <li>{{ $reason }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="surface p-6 text-center text-xs text-slate-500">No monitoring snapshots stored. Click “Refresh monitoring” to sync production model metrics from the AI engine.</div>
        @endforelse
    </section>
@endsection
