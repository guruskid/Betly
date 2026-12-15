@extends('layouts.admin')

@section('title', 'AI engine')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">AI engine</h2>
            <p class="mt-1 text-xs text-slate-500">FastAPI service, Dixon–Coles goal model and XGBoost calibration.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.ai.train') }}">@csrf<button class="btn-secondary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="cpu" class="h-3.5 w-3.5"></i> Retrain model</button></form>
            <form method="POST" action="{{ route('admin.ai.generate') }}">@csrf<button class="btn-primary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="sparkles" class="h-3.5 w-3.5"></i> Generate predictions</button></form>
        </div>
    </div>

    <div class="mt-5 grid gap-4 lg:grid-cols-3">
        <div class="surface p-5">
            <div class="flex items-center justify-between">
                <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Service health</p>
                <span class="badge {{ ($health['available'] ?? false) ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-rose-400/20 bg-rose-400/10 text-rose-300 ring-rose-400/20' }}">{{ ($health['available'] ?? false) ? 'Online' : 'Offline' }}</span>
            </div>
            <div class="mt-4 space-y-2 text-[11px]">
                <div class="flex justify-between"><span class="text-slate-500">Status</span><span class="text-slate-300">{{ $health['status'] ?? 'unavailable' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Service</span><span class="font-mono text-slate-300">{{ $health['service'] ?? '—' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Version</span><span class="font-mono text-slate-300">{{ $health['version'] ?? '—' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Model loaded</span><span class="text-slate-300">{{ ($health['model_loaded'] ?? false) ? 'Yes' : 'No' }}</span></div>
            </div>
            @if (! ($health['available'] ?? false))
                <p class="mt-3 rounded-lg border border-rose-400/15 bg-rose-500/[0.05] p-2.5 text-[10px] leading-relaxed text-rose-200/80">Start the engine: <span class="font-mono">cd ai-engine && .venv/bin/uvicorn app.main:app --port 8100</span></p>
            @endif
        </div>

        <div class="surface p-5 lg:col-span-2">
            <div class="flex items-center justify-between">
                <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Loaded model</p>
                <span class="badge {{ ($model['experimental'] ?? true) ? 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20' : 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' }}">{{ ($model['experimental'] ?? true) ? 'Experimental' : 'Calibrated' }}</span>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['label' => 'Version', 'value' => $model['version'] ?? '—'],
                    ['label' => 'Training samples', 'value' => number_format((int) ($model['samples'] ?? 0))],
                    ['label' => 'Outcome accuracy', 'value' => isset($model['metrics']['outcome_accuracy']) ? $model['metrics']['outcome_accuracy'] : '—'],
                    ['label' => 'Validation log loss', 'value' => isset($model['metrics']['outcome_log_loss']) ? $model['metrics']['outcome_log_loss'] : '—'],
                ] as $item)
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.025] p-3">
                        <p class="text-[9px] uppercase tracking-wider text-slate-500">{{ $item['label'] }}</p>
                        <p class="mt-1 truncate font-mono text-xs font-semibold text-white">{{ $item['value'] }}</p>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 space-y-2 text-[11px]">
                <div class="flex justify-between"><span class="text-slate-500">Trained at</span><span class="text-slate-300">{{ $model['trained_at'] ?? 'Never' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Minimum samples</span><span class="text-slate-300">{{ $model['minimum_samples'] ?? '—' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Last prediction run</span><span class="text-slate-300">{{ $settings['last_run_at'] ?? 'Not yet' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Last trained</span><span class="text-slate-300">{{ $settings['last_trained_at'] ?? 'Not yet' }}</span></div>
            </div>
            @if (! empty($settings['last_error']))
                <p class="mt-3 rounded-lg border border-rose-400/15 bg-rose-500/[0.05] p-2.5 text-[10px] leading-relaxed text-rose-200/80">{{ $settings['last_error'] }}</p>
            @endif
        </div>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-[1fr_1fr]">
        <form method="POST" action="{{ route('admin.ai.update') }}" class="surface p-5 sm:p-6">
            @csrf @method('PATCH')
            <h3 class="font-display text-[16px] font-bold text-white">Prediction settings</h3>
            <p class="mt-1 text-[11px] text-slate-500">These thresholds control recommendation filtering and confidence display.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="minimum_probability">Min probability</label>
                    <input id="minimum_probability" name="minimum_probability" type="number" min="1" max="99" value="{{ $settings['minimum_probability'] }}" class="input">
                </div>
                <div>
                    <label class="label" for="medium_confidence">Medium score</label>
                    <input id="medium_confidence" name="medium_confidence" type="number" min="1" max="99" value="{{ $settings['medium_confidence'] }}" class="input">
                </div>
                <div>
                    <label class="label" for="high_confidence">High score</label>
                    <input id="high_confidence" name="high_confidence" type="number" min="1" max="100" value="{{ $settings['high_confidence'] }}" class="input">
                </div>
            </div>
            <div class="mt-4">
                <label class="label" for="experimental_notice">Experimental notice</label>
                <textarea id="experimental_notice" name="experimental_notice" rows="3" class="textarea">{{ $settings['experimental_notice'] }}</textarea>
            </div>
            <button type="submit" class="btn-primary btn-sm mt-4">Save AI settings</button>
        </form>

        <div class="surface p-5 sm:p-6">
            <h3 class="font-display text-[16px] font-bold text-white">Training pipeline</h3>
            <p class="mt-1 text-[11px] text-slate-500">Training builds a leakage-safe dataset from finished fixtures only. League positions are recomputed progressively before each kick-off.</p>
            <div class="mt-4 rounded-xl border border-white/[0.06] bg-ink-900/60 p-4 font-mono text-[10px] leading-relaxed text-slate-400">
                <p>php artisan betly:train-ai</p>
                <p class="mt-1">php artisan betly:generate-predictions --force</p>
                <p class="mt-1">php artisan betly:settle-predictions</p>
                <p class="mt-1">php artisan betly:sync-football --details</p>
            </div>
            <p class="mt-3 text-[10px] leading-relaxed text-slate-500">The model remains experimental until the validated sample reaches the configured minimum. ML blending only activates when validation log loss improves on the Poisson baseline.</p>
            <a href="{{ route('admin.integrations.football') }}" class="btn-secondary btn-sm mt-4">Configure football provider</a>
        </div>
    </div>

    <div class="mt-5 surface p-5 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="font-display text-[16px] font-bold text-white">Qwen3 analysis layer</h3>
                    <span class="badge {{ ($analysisHealth['available'] ?? false) && ($analysisHealth['model_available'] ?? false) ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20' }}">
                        {{ $analysisHealth['status'] ?? 'unavailable' }}
                    </span>
                </div>
                <p class="mt-1 text-[11px] text-slate-500">Reviews verified model output. It never produces probabilities and never blocks prediction generation.</p>
            </div>
            <form method="POST" action="{{ route('admin.ai.analysis.queue') }}">
                @csrf
                <button class="btn-secondary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="wand-sparkles" class="h-3.5 w-3.5"></i> Queue reviews</button>
            </form>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            @foreach ([
                ['label' => 'Ollama model', 'value' => $analysisHealth['model'] ?? '—'],
                ['label' => 'Completed', 'value' => number_format((int) ($analysisStats['completed'] ?? 0))],
                ['label' => 'Queued', 'value' => number_format((int) ($analysisStats['pending'] ?? 0))],
                ['label' => 'Failed', 'value' => number_format((int) ($analysisStats['failed'] ?? 0))],
                ['label' => 'Skipped', 'value' => number_format((int) ($analysisStats['skipped'] ?? 0))],
                ['label' => 'Qwen / deterministic', 'value' => number_format((int) ($analysisStats['qwen'] ?? 0)).' / '.number_format((int) ($analysisStats['deterministic'] ?? 0))],
            ] as $item)
                <div class="rounded-xl border border-white/[0.06] bg-white/[0.025] p-3">
                    <p class="text-[9px] uppercase tracking-wider text-slate-500">{{ $item['label'] }}</p>
                    <p class="mt-1 truncate font-mono text-xs font-semibold text-white">{{ $item['value'] }}</p>
                </div>
            @endforeach
        </div>

        @if ($recentAnalyses->isNotEmpty())
            <div class="mt-4 divide-y divide-white/[0.05]">
                @foreach ($recentAnalyses as $analysis)
                    <div class="flex flex-col gap-1 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="truncate text-[12px] font-medium text-slate-200">
                                {{ $analysis->fixture?->fixtureLabel() ?? 'Fixture #'.$analysis->fixture_id }}
                            </p>
                            <p class="truncate text-[10px] text-slate-500">{{ $analysis->summary ?: 'No summary stored.' }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2 text-[10px] text-slate-500">
                            <span class="badge border-white/[0.06] bg-white/[0.03] text-slate-300">{{ $analysis->status }}</span>
                            <span class="badge border-white/[0.06] bg-white/[0.03] text-slate-300">{{ $analysis->source ?? '—' }}</span>
                            <span>{{ $analysis->data_quality ?? '—' }}</span>
                            <span>{{ $analysis->duration_ms ? number_format($analysis->duration_ms / 1000, 1).'s' : '—' }}</span>
                            <span>{{ $analysis->completed_at?->diffForHumans() ?? $analysis->updated_at?->diffForHumans() }}</span>
                        </div>
                    </div>
                    @if ($analysis->error)
                        <p class="pb-2 text-[10px] text-amber-300/80">{{ $analysis->error }}</p>
                    @endif
                @endforeach
            </div>
        @else
            <p class="mt-4 rounded-xl border border-white/[0.06] bg-white/[0.025] p-4 text-[11px] text-slate-500">No AI reviews yet. Analyses are queued after predictions are generated once <span class="font-mono">AI_ANALYSIS_ENABLED=true</span>.</p>
        @endif
    </div>
@endsection
