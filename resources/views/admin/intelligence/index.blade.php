@extends('layouts.admin')

@section('title', 'Model intelligence')

@section('content')
    @php
        $metric = function (?array $metrics, array $keys): string {
            foreach ($keys as $key) {
                if (isset($metrics[$key]) && is_numeric($metrics[$key])) {
                    return number_format((float) $metrics[$key], 4);
                }
            }
            return '—';
        };
        $algorithms = collect($catalog['algorithms'] ?? [])->filter(fn ($entry) => is_array($entry) && ($entry['key'] ?? null));
    @endphp

    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Model intelligence</h2>
            <p class="mt-1 text-xs text-slate-500">Central registry, validation, ensembles, champion/challenger deployment and monitoring for every sport and market.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.intelligence.monitor') }}" class="btn-secondary btn-sm"><i data-lucide="activity" class="h-3.5 w-3.5"></i> Monitoring</a>
            <form method="POST" action="{{ route('admin.intelligence.sync') }}">@csrf<button class="btn-primary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i> Sync engine registry</button></form>
        </div>
    </div>

    <div id="overview" class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
        @foreach ([
            ['label' => 'Registered models', 'value' => $overview['total_models']],
            ['label' => 'Training now', 'value' => $overview['models_training']],
            ['label' => 'Production', 'value' => $overview['production_models']],
            ['label' => 'Champions', 'value' => $overview['champion_models']],
            ['label' => 'Challengers', 'value' => $overview['challenger_models']],
            ['label' => 'Failed', 'value' => $overview['failed_models']],
        ] as $card)
            <div class="surface p-4">
                <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ $card['label'] }}</p>
                <p class="mt-2 font-display text-2xl font-bold text-white">{{ number_format((int) $card['value']) }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-3 text-[10px] text-slate-500">Existing XGBoost artifacts stay registered as incumbents and remain operational until an authorised promotion replaces them. Rollback is immediate.</div>

    <section id="models" class="mt-6 surface p-5 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h3 class="font-display text-[16px] font-bold text-white">Model registry &amp; comparisons</h3>
                <p class="mt-1 text-[11px] text-slate-500">Every model is versioned per sport and market with validation, calibration, features and artifact metadata.</p>
            </div>
            <form method="GET" action="{{ route('admin.intelligence.index') }}" class="flex flex-wrap gap-2">
                <select name="sport" class="select h-9 w-32 text-xs">
                    <option value="">All sports</option>
                    @foreach ($sports as $sportOption)
                        <option value="{{ $sportOption['key'] }}" @selected(($filters['sport'] ?? '') === $sportOption['key'])>{{ $sportOption['label'] }}</option>
                    @endforeach
                </select>
                <input name="market" value="{{ $filters['market'] ?? '' }}" placeholder="Market code" class="input h-9 w-36 text-xs">
                <select name="status" class="select h-9 w-32 text-xs">
                    <option value="">All statuses</option>
                    @foreach (['production', 'champion', 'challenger', 'trained', 'validating', 'training', 'failed', 'deprecated'] as $statusOption)
                        <option value="{{ $statusOption }}" @selected(($filters['status'] ?? '') === $statusOption)>{{ ucfirst($statusOption) }}</option>
                    @endforeach
                </select>
                <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
            </form>
        </div>

        <div class="table-shell mt-4 overflow-x-auto">
            <table class="w-full min-w-[1180px] text-left text-xs">
                <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Model</th>
                        <th class="px-3 py-3 font-semibold">Sport / market</th>
                        <th class="px-3 py-3 font-semibold">Version</th>
                        <th class="px-3 py-3 font-semibold">Status</th>
                        <th class="px-3 py-3 text-right font-semibold">Validation</th>
                        <th class="px-3 py-3 font-semibold">Promotion gate</th>
                        <th class="px-4 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/[0.05]">
                    @forelse ($models as $model)
                        @php
                            $metrics = $model->validation_metrics ?? [];
                            $recommendation = $model->promotion_recommendation ?? [];
                            $isRegression = ($model->task ?? '') === 'regression';
                        @endphp
                        <tr class="align-top transition hover:bg-white/[0.02]">
                            <td class="px-4 py-3">
                                <p class="font-mono text-[10px] text-slate-200">{{ $model->model_id }}</p>
                                <p class="mt-1 text-[10px] text-slate-500">{{ $model->algorithm }} · {{ str_replace('_', ' ', $model->model_type) }}</p>
                                <p class="mt-1 text-[10px] text-slate-600">{{ number_format((int) ($metrics['samples'] ?? $metrics['validation_samples'] ?? 0)) }} eval rows · {{ $model->training_duration_ms !== null ? $model->training_duration_ms.'ms' : 'n/a' }}</p>
                            </td>
                            <td class="px-3 py-3">
                                <p class="text-slate-200">{{ ucfirst(str_replace('_', ' ', $model->sport)) }}</p>
                                <p class="mt-0.5 text-[10px] text-slate-500">{{ $model->market }}</p>
                            </td>
                            <td class="px-3 py-3 font-mono text-[10px] text-slate-300">{{ $model->version }}</td>
                            <td class="px-3 py-3">
                                <span class="badge {{ $model->statusBadgeClasses() }}">{{ $model->statusLabel() }}</span>
                                @if ($model->is_champion)<span class="mt-1 block text-[9px] uppercase tracking-wider text-emerald-300">Champion</span>@endif
                                @if ($model->is_incumbent)<span class="mt-1 block text-[9px] uppercase tracking-wider text-slate-500">Incumbent</span>@endif
                            </td>
                            <td class="px-3 py-3 text-right font-mono text-[10px] text-slate-300">
                                @if ($isRegression)
                                    <p>MAE {{ $metric($metrics, ['mae']) }} · RMSE {{ $metric($metrics, ['rmse']) }}</p>
                                    <p class="mt-1">R² {{ $metric($metrics, ['r2']) }}</p>
                                @else
                                    <p>Log loss {{ $metric($metrics, ['log_loss', 'outcome_log_loss', 'served_outcome_log_loss']) }}</p>
                                    <p class="mt-1">Brier {{ $metric($metrics, ['brier_score']) }} · ECE {{ $metric($metrics, ['calibration_error', 'ece_after']) }}</p>
                                @endif
                                <p class="mt-1 text-slate-600">Calibration: {{ $model->calibration_metrics['method'] ?? 'n/a' }}</p>
                            </td>
                            <td class="px-3 py-3 text-[10px]">
                                @if (! empty($recommendation))
                                    <span class="badge {{ ($recommendation['recommended'] ?? false) ? 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30' : 'bg-amber-500/15 text-amber-300 ring-amber-400/25' }}">{{ ($recommendation['recommended'] ?? false) ? 'Recommended' : 'Not recommended' }}</span>
                                    <p class="mt-1.5 max-w-[260px] text-slate-500">{{ \Illuminate\Support\Str::limit(implode(' ', (array) ($recommendation['reasons'] ?? [])), 150) }}</p>
                                @else
                                    <span class="text-slate-600">No gate run</span>
                                @endif
                                @if (! empty($model->dataset_version))
                                    <p class="mt-1 font-mono text-[9px] text-slate-600">{{ $model->dataset_version }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($model->status === 'challenger' || $model->status === 'trained')
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        @if ($recommendation['recommended'] ?? false)
                                            <form method="POST" action="{{ route('admin.intelligence.promote') }}">
                                                @csrf
                                                <input type="hidden" name="model_id" value="{{ $model->model_id }}">
                                                <input type="hidden" name="reason" value="Approved from Model Intelligence dashboard.">
                                                <button class="btn-primary btn-sm" onclick="return confirm('Approve promotion to production?') && window.setButtonLoading(this)"><i data-lucide="arrow-up-circle" class="h-3.5 w-3.5"></i> Approve</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.intelligence.reject') }}">
                                            @csrf
                                            <input type="hidden" name="model_id" value="{{ $model->model_id }}">
                                            <input type="hidden" name="reason" value="Rejected from Model Intelligence dashboard.">
                                            <button class="btn-secondary btn-sm" onclick="return confirm('Reject this challenger?')"><i data-lucide="x-circle" class="h-3.5 w-3.5"></i> Reject</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="text-[10px] text-slate-600">{{ $model->isProduction() ? 'Serving' : 'Retained' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No models registered yet. Use “Sync engine registry” to mirror the Python registry, or start a training job below.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section id="comparison" class="surface p-5 sm:p-6">
            <h3 class="font-display text-[16px] font-bold text-white">Algorithm comparison</h3>
            <p class="mt-1 text-[11px] text-slate-500">Walk-forward out-of-sample comparison for one sport and market. Rankings use probability loss and calibration, never accuracy or short-term ROI alone.</p>
            <form method="POST" action="{{ route('admin.intelligence.compare') }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="label" for="compare_sport">Sport</label>
                        <select id="compare_sport" name="sport" class="select" required>
                            @foreach ($sports as $sportOption)
                                <option value="{{ $sportOption['key'] }}">{{ $sportOption['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="compare_market">Market</label>
                        <input id="compare_market" name="market" value="match_result" class="input" required>
                    </div>
                    <div>
                        <label class="label" for="compare_folds">Folds</label>
                        <input id="compare_folds" name="folds" type="number" min="2" max="8" value="4" class="input">
                    </div>
                </div>
                <div>
                    <p class="label">Candidate algorithms (leave empty for all compatible)</p>
                    <div class="mt-1 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($algorithms as $algorithm)
                            <label class="flex items-center gap-2 rounded-lg border border-white/[0.06] bg-white/[0.02] px-3 py-2 text-[10px] text-slate-300">
                                <input type="checkbox" name="algorithms[]" value="{{ $algorithm['key'] }}" class="rounded border-white/20 bg-white/5">
                                <span>{{ $algorithm['label'] }}</span>
                                @if (! ($algorithm['available'] ?? true))
                                    <span class="ml-auto text-[9px] text-slate-600" title="{{ $algorithm['availability_reason'] ?? '' }}">optional</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="label" for="compare_since">Since (optional)</label>
                        <input id="compare_since" name="since" type="date" class="input">
                    </div>
                    <label class="flex items-center gap-2 pb-2 text-[10px] text-slate-400">
                        <input type="checkbox" name="real_only" value="1" class="rounded border-white/20 bg-white/5"> Exclude demo fixtures
                    </label>
                    <button class="btn-primary btn-sm ml-auto" onclick="window.setButtonLoading(this)"><i data-lucide="git-compare" class="h-3.5 w-3.5"></i> Run comparison</button>
                </div>
            </form>

            <div class="table-shell mt-4 overflow-x-auto">
                <table class="w-full min-w-[560px] text-left text-[11px]">
                    <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                        <tr>
                            <th class="px-3 py-2.5 font-semibold">Comparison</th>
                            <th class="px-3 py-2.5 font-semibold">Best</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Score</th>
                            <th class="px-3 py-2.5 text-right font-semibold">When</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @forelse ($comparisons as $comparison)
                            <tr class="align-top">
                                <td class="px-3 py-2.5">
                                    <p class="text-slate-200">{{ ucfirst(str_replace('_', ' ', $comparison->sport)) }} · {{ $comparison->market }}</p>
                                    <p class="mt-0.5 text-[10px] text-slate-500">{{ $comparison->samples }} matches · {{ $comparison->folds }} folds</p>
                                    <details class="mt-1">
                                        <summary class="cursor-pointer text-[10px] text-slate-500 hover:text-slate-300">Ranking &amp; metrics</summary>
                                        <div class="mt-1.5 space-y-0.5 font-mono text-[9px] text-slate-400">
                                            @foreach ((array) $comparison->ranking as $rank => $algorithm)
                                                <p>{{ $rank + 1 }}. {{ $algorithm }}</p>
                                            @endforeach
                                            @foreach ((array) $comparison->results as $result)
                                                @if (is_array($result) && isset($result['algorithm']))
                                                    @php $rm = is_array($result['metrics'] ?? null) ? $result['metrics'] : []; @endphp
                                                    <p class="text-slate-600">{{ $result['algorithm'] }}: {{ isset($rm['log_loss']) ? 'logloss '.$rm['log_loss'] : (isset($rm['mae']) ? 'mae '.$rm['mae'] : ($result['error'] ?? 'unavailable')) }}</p>
                                                @endif
                                            @endforeach
                                        </div>
                                    </details>
                                </td>
                                <td class="px-3 py-2.5 text-electric-300">{{ $comparison->best_algorithm ?? '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-[10px] text-slate-300">
                                    @php $bm = $comparison->best_metrics ?? []; @endphp
                                    @if (isset($bm['log_loss']))
                                        LL {{ $bm['log_loss'] }}<br>Brier {{ $bm['brier_score'] ?? '—' }}
                                    @elseif (isset($bm['mae']))
                                        MAE {{ $bm['mae'] }}<br>RMSE {{ $bm['rmse'] ?? '—' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-right text-[10px] text-slate-500">{{ $comparison->generated_at?->format('d M, H:i') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-8 text-center text-slate-500">No comparisons stored yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section id="training" class="surface p-5 sm:p-6">
            <h3 class="font-display text-[16px] font-bold text-white">Training management</h3>
            <p class="mt-1 text-[11px] text-slate-500">Training runs asynchronously in the Python engine. New models register as challengers and never overwrite production automatically.</p>
            <form method="POST" action="{{ route('admin.intelligence.train') }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="label" for="train_sport">Sport</label>
                        <select id="train_sport" name="sport" class="select" required>
                            @foreach ($sports as $sportOption)
                                <option value="{{ $sportOption['key'] }}">{{ $sportOption['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="train_market">Market</label>
                        <input id="train_market" name="market" value="match_result" class="input" required>
                    </div>
                    <div>
                        <label class="label" for="train_calibration">Calibration</label>
                        <select id="train_calibration" name="calibration_method" class="select">
                            <option value="auto">Auto (Platt/Isotonic)</option>
                            <option value="platt">Platt scaling</option>
                            <option value="isotonic">Isotonic regression</option>
                            <option value="temperature">Temperature</option>
                            <option value="none">None</option>
                        </select>
                    </div>
                </div>
                <div>
                    <p class="label">Algorithms (leave empty for defaults)</p>
                    <div class="mt-1 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($algorithms as $algorithm)
                            <label class="flex items-center gap-2 rounded-lg border border-white/[0.06] bg-white/[0.02] px-3 py-2 text-[10px] text-slate-300">
                                <input type="checkbox" name="algorithms[]" value="{{ $algorithm['key'] }}" class="rounded border-white/20 bg-white/5">
                                <span>{{ $algorithm['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="label" for="train_min_eval">Min eval samples</label>
                        <input id="train_min_eval" name="min_eval_samples" type="number" min="5" max="100000" value="{{ config('betly.model_intelligence.minimum_evaluation_samples', 30) }}" class="input">
                    </div>
                    <div>
                        <label class="label" for="train_since">Since (optional)</label>
                        <input id="train_since" name="since" type="date" class="input">
                    </div>
                    <div>
                        <label class="label" for="train_notes">Notes</label>
                        <input id="train_notes" name="notes" class="input" placeholder="provider dataset">
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-[10px] text-slate-400">
                        <input type="checkbox" name="real_only" value="1" class="rounded border-white/20 bg-white/5"> Exclude demo fixtures
                    </label>
                    <button class="btn-primary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="cpu" class="h-3.5 w-3.5"></i> Start training</button>
                </div>
            </form>

            <div class="mt-5 space-y-2">
                @forelse ($trainingJobs as $job)
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-3 text-[11px]">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="font-medium text-slate-200">#{{ $job->id }} · {{ $job->job_type }} · {{ $job->sport }}/{{ $job->market }}</p>
                                <p class="mt-0.5 text-[10px] text-slate-500">{{ $job->algorithms && count($job->algorithms) ? implode(', ', $job->algorithms) : 'default algorithms' }} · {{ $job->samples ? number_format($job->samples).' matches' : 'dataset pending' }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="badge {{ match($job->status) { 'completed' => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30', 'failed' => 'bg-rose-500/15 text-rose-300 ring-rose-400/25', 'running' => 'bg-sky-500/15 text-sky-300 ring-sky-400/25', default => 'bg-slate-500/15 text-slate-300 ring-slate-400/20' } }}">{{ ucfirst($job->status) }}</span>
                                @if (in_array($job->status, ['queued', 'running'], true))
                                    <form method="POST" action="{{ route('admin.intelligence.jobs.cancel', $job) }}">
                                        @csrf
                                        <button class="icon-btn h-7 w-7 hover:border-rose-400/30 hover:text-rose-300" title="Cancel job"><i data-lucide="ban" class="h-3 w-3"></i></button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        @if ($job->error)
                            <p class="mt-2 rounded-lg border border-rose-400/15 bg-rose-500/[0.05] p-2 text-[10px] text-rose-200/80">{{ $job->error }}</p>
                        @endif
                        @if ($job->logs)
                            <details class="mt-2">
                                <summary class="cursor-pointer text-[10px] text-slate-500 hover:text-slate-300">Training log</summary>
                                <pre class="mt-1 whitespace-pre-wrap font-mono text-[9px] leading-relaxed text-slate-400">{{ $job->logs }}</pre>
                            </details>
                        @endif
                        @if ($job->result)
                            <details class="mt-1">
                                <summary class="cursor-pointer text-[10px] text-slate-500 hover:text-slate-300">View result payload</summary>
                                <pre class="mt-1 max-h-48 overflow-auto whitespace-pre-wrap font-mono text-[9px] leading-relaxed text-slate-400">{{ json_encode($job->result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            </details>
                        @endif
                    </div>
                @empty
                    <p class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-4 text-center text-[11px] text-slate-500">No training jobs yet.</p>
                @endforelse
            </div>
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section id="ensembles" class="surface p-5 sm:p-6">
            <h3 class="font-display text-[16px] font-bold text-white">Ensemble management</h3>
            <p class="mt-1 text-[11px] text-slate-500">Weighted averaging, soft voting, stacking and meta-learning are only recommended when chronological validation beats the best component model.</p>
            <form method="POST" action="{{ route('admin.intelligence.ensembles') }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="label" for="ensemble_name">Ensemble name</label>
                        <input id="ensemble_name" name="name" value="Sport ensemble" class="input" required>
                    </div>
                    <div>
                        <label class="label" for="ensemble_method">Method</label>
                        <select id="ensemble_method" name="method" class="select" required>
                            @foreach ((array) config('betly.model_intelligence.ensemble_methods') as $method)
                                <option value="{{ $method }}">{{ ucfirst(str_replace('_', ' ', $method)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="ensemble_sport">Sport</label>
                        <select id="ensemble_sport" name="sport" class="select" required>
                            @foreach ($sports as $sportOption)
                                <option value="{{ $sportOption['key'] }}">{{ $sportOption['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="ensemble_market">Market</label>
                        <input id="ensemble_market" name="market" value="match_result" class="input" required>
                    </div>
                </div>
                <div>
                    <label class="label" for="ensemble_members">Member models (select at least two)</label>
                    <select id="ensemble_members" name="member_ids[]" multiple size="6" class="select min-h-32" required>
                        @foreach ($models as $model)
                            @continue($model->model_type === 'ensemble')
                            <option value="{{ $model->model_id }}">{{ $model->sport }} / {{ $model->market }} · {{ $model->algorithm }} v{{ $model->version }} · {{ $model->statusLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <label class="label" for="ensemble_min_eval">Min eval samples</label>
                        <input id="ensemble_min_eval" name="min_eval_samples" type="number" min="5" max="100000" value="{{ config('betly.model_intelligence.minimum_evaluation_samples', 30) }}" class="input h-9 w-28">
                    </div>
                    <label class="flex items-center gap-2 pb-2 text-[10px] text-slate-400">
                        <input type="checkbox" name="real_only" value="1" class="rounded border-white/20 bg-white/5"> Exclude demo fixtures
                    </label>
                    <button class="btn-primary btn-sm" onclick="window.setButtonLoading(this)"><i data-lucide="layers" class="h-3.5 w-3.5"></i> Evaluate ensemble</button>
                </div>
            </form>

            <div class="mt-4 space-y-2">
                @forelse ($ensembles as $ensemble)
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-3 text-[11px]">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="font-medium text-slate-200">{{ $ensemble->name }}</p>
                                <p class="mt-0.5 text-[10px] text-slate-500">{{ ucfirst(str_replace('_', ' ', $ensemble->sport)) }} · {{ $ensemble->market }} · {{ str_replace('_', ' ', $ensemble->method) }}</p>
                            </div>
                            <span class="badge {{ match($ensemble->status) { 'production' => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30', 'challenger' => 'bg-sky-500/15 text-sky-300 ring-sky-400/25', default => 'bg-amber-500/15 text-amber-300 ring-amber-400/25' } }}">{{ ucfirst($ensemble->status) }}</span>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ((array) ($ensemble->member_weights ?? []) as $memberId => $weight)
                                <span class="badge border-white/10 bg-white/5 text-slate-300 ring-white/10">{{ $memberId }} · {{ number_format(((float) $weight) * 100, 1) }}%</span>
                            @endforeach
                        </div>
                        <p class="mt-2 text-[10px] text-slate-500">{{ \Illuminate\Support\Str::limit(implode(' ', (array) ($ensemble->promotion_recommendation['reasons'] ?? [])), 180) }}</p>
                        <p class="mt-1 font-mono text-[9px] text-slate-600">Log loss {{ $metric($ensemble->validation_metrics ?? [], ['log_loss']) }} · Brier {{ $metric($ensemble->validation_metrics ?? [], ['brier_score']) }} · {{ ($ensemble->validation_metrics['samples'] ?? '—') }} eval rows</p>
                    </div>
                @empty
                    <p class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-4 text-center text-[11px] text-slate-500">No ensembles evaluated yet.</p>
                @endforelse
            </div>
        </section>

        <section id="deployments" class="surface p-5 sm:p-6">
            <h3 class="font-display text-[16px] font-bold text-white">Deployment management</h3>
            <p class="mt-1 text-[11px] text-slate-500">Promotion requires administrator approval. Rollback immediately restores the previous retained artifact; production artifacts are never overwritten.</p>
            <form method="POST" action="{{ route('admin.intelligence.rollback') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <div>
                    <label class="label" for="rollback_sport">Sport</label>
                    <select id="rollback_sport" name="sport" class="select" required>
                        @foreach ($sports as $sportOption)
                            <option value="{{ $sportOption['key'] }}">{{ $sportOption['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="rollback_market">Market</label>
                    <input id="rollback_market" name="market" value="match_result" class="input" required>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="rollback_target">Target model (leave empty for previous production)</label>
                    <select id="rollback_target" name="target_model_id" class="select">
                        <option value="">Previous production model</option>
                        @foreach ($models as $model)
                            <option value="{{ $model->model_id }}">{{ $model->sport }} / {{ $model->market }} · {{ $model->algorithm }} · {{ $model->version }} · {{ $model->statusLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="rollback_reason">Rollback reason</label>
                    <input id="rollback_reason" name="reason" class="input" placeholder="Degradation or operational incident">
                </div>
                <div class="sm:col-span-2 flex justify-end">
                    <button class="btn-secondary btn-sm" onclick="return confirm('Roll back the production model for this sport and market?') && window.setButtonLoading(this)"><i data-lucide="undo-2" class="h-3.5 w-3.5"></i> Roll back production</button>
                </div>
            </form>

            <div class="table-shell mt-4 overflow-x-auto">
                <table class="w-full min-w-[560px] text-left text-[11px]">
                    <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                        <tr>
                            <th class="px-3 py-2.5 font-semibold">When</th>
                            <th class="px-3 py-2.5 font-semibold">Action</th>
                            <th class="px-3 py-2.5 font-semibold">Model</th>
                            <th class="px-3 py-2.5 font-semibold">Actor / reason</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @forelse ($deployments as $deployment)
                            <tr class="align-top">
                                <td class="px-3 py-2.5 text-[10px] text-slate-500">{{ $deployment->decided_at?->format('d M Y, H:i') ?? $deployment->created_at?->format('d M Y, H:i') }}</td>
                                <td class="px-3 py-2.5"><span class="badge {{ match($deployment->action) { 'promote' => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30', 'rollback' => 'bg-amber-500/15 text-amber-300 ring-amber-400/25', 'reject' => 'bg-rose-500/15 text-rose-300 ring-rose-400/25', default => 'bg-slate-500/15 text-slate-300 ring-slate-400/20' } }}">{{ ucfirst(str_replace('_', ' ', $deployment->action)) }}</span></td>
                                <td class="px-3 py-2.5">
                                    <p class="font-mono text-[10px] text-slate-200">{{ $deployment->model_id }}</p>
                                    <p class="text-[10px] text-slate-500">{{ $deployment->sport }}/{{ $deployment->market }}@if($deployment->previous_model_id)<br>from {{ $deployment->previous_model_id }}@endif</p>
                                </td>
                                <td class="px-3 py-2.5 text-[10px] text-slate-400">
                                    <p>{{ $deployment->actor ?? 'system' }}</p>
                                    <p class="mt-0.5 text-slate-600">{{ \Illuminate\Support\Str::limit((string) $deployment->reason, 100) }}</p>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-8 text-center text-slate-500">No deployments recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section id="monitoring" class="mt-6 surface p-5 sm:p-6">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h3 class="font-display text-[16px] font-bold text-white">Production monitoring</h3>
                <p class="mt-1 text-[11px] text-slate-500">Prediction accuracy, Log Loss, Brier score, calibration, feature drift and degradation on live settled predictions.</p>
            </div>
            <a href="{{ route('admin.intelligence.monitor') }}" class="btn-secondary btn-sm">Full monitoring view</a>
        </div>
        <div class="table-shell mt-4 overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-xs">
                <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Production model</th>
                        <th class="px-3 py-3 font-semibold">Live metrics</th>
                        <th class="px-3 py-3 font-semibold">Calibration</th>
                        <th class="px-3 py-3 font-semibold">Degradation</th>
                        <th class="px-3 py-3 font-semibold">Feature / data drift</th>
                        <th class="px-4 py-3 text-right font-semibold">Captured</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/[0.05]">
                    @forelse ($monitoring as $entry)
                        @php
                            $live = $entry->live_metrics ?? [];
                            $degradation = $entry->degradation ?? [];
                            $drift = $entry->feature_drift ?? [];
                        @endphp
                        <tr class="align-top">
                            <td class="px-4 py-3">
                                <p class="font-mono text-[10px] text-slate-200">{{ $entry->model_id }}</p>
                                <p class="mt-1 text-[10px] text-slate-500">{{ $entry->sport }} / {{ $entry->market }}</p>
                            </td>
                            <td class="px-3 py-3 font-mono text-[10px] text-slate-300">
                                <p>{{ number_format((int) ($live['samples'] ?? 0)) }} samples · acc {{ $live['accuracy'] ?? '—' }}</p>
                                <p class="mt-1">LL {{ $live['log_loss'] ?? '—' }} · Brier {{ $live['brier_score'] ?? '—' }}</p>
                            </td>
                            <td class="px-3 py-3 font-mono text-[10px] text-slate-300">
                                <p>ECE {{ $entry->calibration_metrics['ece_after'] ?? '—' }}</p>
                                <p class="mt-1 text-slate-600">{{ $entry->calibration_metrics['method'] ?? 'n/a' }}</p>
                            </td>
                            <td class="px-3 py-3">
                                <span class="badge {{ ($degradation['degraded'] ?? false) ? 'bg-rose-500/15 text-rose-300 ring-rose-400/25' : (($degradation['status'] ?? '') === 'watch' ? 'bg-amber-500/15 text-amber-300 ring-amber-400/25' : 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30') }}">{{ ucfirst(str_replace('_', ' ', (string) ($degradation['status'] ?? 'unavailable'))) }}</span>
                                @if (! empty($degradation['reasons']))
                                    <p class="mt-1 max-w-[200px] text-[10px] text-slate-500">{{ \Illuminate\Support\Str::limit(implode(' ', (array) $degradation['reasons']), 140) }}</p>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-[10px]">
                                <span class="badge {{ ($drift['status'] ?? 'unavailable') === 'drift_detected' ? 'bg-rose-500/15 text-rose-300 ring-rose-400/25' : (($drift['status'] ?? '') === 'watch' ? 'bg-amber-500/15 text-amber-300 ring-amber-400/25' : 'bg-slate-500/15 text-slate-300 ring-slate-400/20') }}">{{ ucfirst(str_replace('_', ' ', (string) ($drift['status'] ?? 'unavailable'))) }}</span>
                                @if (isset($drift['max_psi']))
                                    <p class="mt-1 font-mono text-slate-500">PSI {{ $drift['max_psi'] }} · z {{ $drift['max_z_shift'] ?? '—' }}</p>
                                @endif
                                @if (! empty($drift['features']))
                                    <p class="mt-1 text-slate-600">{{ count((array) $drift['features']) }} drifting feature(s)</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right text-[10px] text-slate-500">{{ $entry->captured_at?->format('d M Y, H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No monitoring snapshots yet. Run “Sync engine registry” or wait for the hourly monitoring job.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
