<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlModel;
use App\Models\MlTrainingJob;
use App\Services\AuditService;
use App\Services\Intelligence\ModelIntelligenceService;
use App\Support\SportCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class ModelIntelligenceController extends Controller
{
    public function index(Request $request, ModelIntelligenceService $intelligence): View
    {
        $filters = $request->validate([
            'sport' => ['nullable', 'string', 'max:30'],
            'market' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'string', 'max:30'],
        ]);

        return view('admin.intelligence.index', [
            ...$intelligence->dashboard($filters['sport'] ?? null, $filters['market'] ?? null, $filters['status'] ?? null),
            'sports' => SportCatalog::options(),
        ]);
    }

    public function monitor(ModelIntelligenceService $intelligence): View
    {
        return view('admin.intelligence.monitor', [
            ...$intelligence->dashboard(),
            'sports' => SportCatalog::options(),
        ]);
    }

    public function sync(Request $request, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        try {
            $registry = $intelligence->syncAll();
            $monitoring = $intelligence->syncMonitoring();
        } catch (Throwable $exception) {
            return back()->with('error', 'Model intelligence sync failed: '.$exception->getMessage());
        }

        $result = ['registry' => $registry, 'monitoring' => $monitoring];
        $audit->record('ml.registry.synced', null, null, $result, $request);

        if ($registry['models'] === 0 && $registry['errors'] !== []) {
            return back()->with('error', 'Model intelligence sync failed: '.implode(' ', array_slice($registry['errors'], 0, 2)));
        }

        return back()->with('success', "Synced {$registry['models']} model(s), {$registry['comparisons']} comparison(s) and {$monitoring['snapshots']} monitoring snapshot(s).");
    }

    public function compare(Request $request, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'sport' => ['required', 'string', Rule::in(SportCatalog::keys())],
            'market' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/'],
            'algorithms' => ['nullable', 'array'],
            'algorithms.*' => ['string', 'max:60'],
            'folds' => ['nullable', 'integer', 'min:2', 'max:8'],
            'since' => ['nullable', 'date'],
            'real_only' => ['nullable', 'boolean'],
        ]);

        $job = $intelligence->dispatchComparison([
            'sport' => $validated['sport'],
            'market' => $validated['market'],
            'algorithms' => array_values($validated['algorithms'] ?? []),
            'folds' => (int) ($validated['folds'] ?? 4),
            'since' => $validated['since'] ?? null,
            'include_demo' => ! (bool) ($validated['real_only'] ?? false),
        ], $request->user());

        $audit->record('ml.comparison.dispatched', $job, null, [
            'job_id' => $job->id,
            'sport' => $job->sport,
            'market' => $job->market,
            'algorithms' => $job->algorithms,
        ], $request);

        if ($job->status === MlTrainingJob::STATUS_FAILED) {
            return back()->with('error', "Comparison job #{$job->id} failed: {$job->error}");
        }

        return back()->with('success', $job->status === MlTrainingJob::STATUS_COMPLETED
            ? "Comparison job #{$job->id} completed."
            : "Comparison job #{$job->id} dispatched ({$job->status}).");
    }

    public function train(Request $request, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'sport' => ['required', 'string', Rule::in(SportCatalog::keys())],
            'market' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/'],
            'algorithms' => ['nullable', 'array'],
            'algorithms.*' => ['string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
            'min_eval_samples' => ['nullable', 'integer', 'min:5', 'max:100000'],
            'calibration_method' => ['nullable', Rule::in(['auto', 'platt', 'isotonic', 'temperature', 'none'])],
            'since' => ['nullable', 'date'],
            'real_only' => ['nullable', 'boolean'],
        ]);

        $job = $intelligence->dispatchCandidates([
            'sport' => $validated['sport'],
            'market' => $validated['market'],
            'algorithms' => array_values($validated['algorithms'] ?? []),
            'notes' => $validated['notes'] ?? null,
            'min_eval_samples' => $validated['min_eval_samples'] ?? null,
            'calibration_method' => $validated['calibration_method'] ?? 'auto',
            'since' => $validated['since'] ?? null,
            'include_demo' => ! (bool) ($validated['real_only'] ?? false),
        ], $request->user());

        $audit->record('ml.training.dispatched', $job, null, [
            'job_id' => $job->id,
            'sport' => $job->sport,
            'market' => $job->market,
            'algorithms' => $job->algorithms,
        ], $request);

        if ($job->status === MlTrainingJob::STATUS_FAILED) {
            return back()->with('error', "Training job #{$job->id} failed: {$job->error}");
        }

        return back()->with('success', $job->status === MlTrainingJob::STATUS_COMPLETED
            ? "Training job #{$job->id} completed."
            : "Training job #{$job->id} dispatched ({$job->status}).");
    }

    public function ensemble(Request $request, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sport' => ['required', 'string', Rule::in(SportCatalog::keys())],
            'market' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/'],
            'method' => ['required', Rule::in((array) config('betly.model_intelligence.ensemble_methods'))],
            'member_ids' => ['required', 'array', 'min:2'],
            'member_ids.*' => ['required', 'string', 'max:191'],
            'min_eval_samples' => ['nullable', 'integer', 'min:5', 'max:100000'],
            'since' => ['nullable', 'date'],
            'real_only' => ['nullable', 'boolean'],
        ]);

        $job = $intelligence->dispatchEnsemble([
            'name' => $validated['name'],
            'sport' => $validated['sport'],
            'market' => $validated['market'],
            'method' => $validated['method'],
            'member_ids' => array_values(array_unique($validated['member_ids'])),
            'min_eval_samples' => $validated['min_eval_samples'] ?? null,
            'since' => $validated['since'] ?? null,
            'include_demo' => ! (bool) ($validated['real_only'] ?? false),
        ], $request->user());

        $audit->record('ml.ensemble.dispatched', $job, null, [
            'job_id' => $job->id,
            'sport' => $job->sport,
            'market' => $job->market,
            'method' => $validated['method'],
            'member_ids' => $validated['member_ids'],
        ], $request);

        if ($job->status === MlTrainingJob::STATUS_FAILED) {
            return back()->with('error', "Ensemble job #{$job->id} failed: {$job->error}");
        }

        return back()->with('success', $job->status === MlTrainingJob::STATUS_COMPLETED
            ? "Ensemble job #{$job->id} completed."
            : "Ensemble job #{$job->id} dispatched ({$job->status}).");
    }

    public function promote(Request $request, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'model_id' => ['required', 'string', Rule::exists('ml_models', 'model_id')],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $model = MlModel::query()->where('model_id', $validated['model_id'])->firstOrFail();
        $before = $audit->snapshot($model);

        try {
            $response = $intelligence->promote($model, $request->user(), $validated['reason'] ?? null);
        } catch (Throwable $exception) {
            return back()->with('error', 'Promotion failed: '.$exception->getMessage());
        }

        $audit->record('ml.model.promoted', $model, $before, [
            'model_id' => $model->model_id,
            'status' => $model->fresh()->status,
            'approved_by' => $request->user()->email,
            'reason' => $validated['reason'] ?? null,
            'engine' => $response,
        ], $request);

        return back()->with('success', "Approved promotion of {$model->model_id}. It is now the production model.");
    }

    public function reject(Request $request, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'model_id' => ['required', 'string', Rule::exists('ml_models', 'model_id')],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $model = MlModel::query()->where('model_id', $validated['model_id'])->firstOrFail();
        $before = $audit->snapshot($model);

        try {
            $intelligence->reject($model, $request->user(), $validated['reason'] ?? null);
        } catch (Throwable $exception) {
            return back()->with('error', 'Rejection failed: '.$exception->getMessage());
        }

        $audit->record('ml.model.rejected', $model, $before, [
            'model_id' => $model->model_id,
            'status' => $model->fresh()->status,
            'rejected_by' => $request->user()->email,
            'reason' => $validated['reason'] ?? null,
        ], $request);

        return back()->with('success', "Rejected challenger {$model->model_id}.");
    }

    public function rollback(Request $request, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'sport' => ['required', 'string', Rule::in(SportCatalog::keys())],
            'market' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/'],
            'reason' => ['nullable', 'string', 'max:500'],
            'target_model_id' => ['nullable', 'string', 'max:191'],
        ]);

        $productionBefore = MlModel::query()
            ->where('sport', $validated['sport'])
            ->where('market', $validated['market'])
            ->where('status', MlModel::STATUS_PRODUCTION)
            ->first();

        try {
            $response = $intelligence->rollback(
                $validated['sport'],
                $validated['market'],
                $request->user(),
                $validated['reason'] ?? null,
                $validated['target_model_id'] ?? null,
            );
        } catch (Throwable $exception) {
            return back()->with('error', 'Rollback failed: '.$exception->getMessage());
        }

        $target = $response['model']['model_id'] ?? null;
        $audit->record('ml.model.rolled_back', $productionBefore, $productionBefore ? $audit->snapshot($productionBefore) : null, [
            'sport' => $validated['sport'],
            'market' => $validated['market'],
            'target_model_id' => $target,
            'rolled_back_by' => $request->user()->email,
            'reason' => $validated['reason'] ?? null,
        ], $request);

        return back()->with('success', "Rolled back {$validated['sport']}/{$validated['market']} to {$target}.");
    }

    public function cancelJob(Request $request, MlTrainingJob $job, ModelIntelligenceService $intelligence, AuditService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        try {
            $cancelled = $intelligence->cancelJob($job);
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $audit->record('ml.job.cancelled', $cancelled, ['status' => $job->status], ['status' => $cancelled->status], $request);

        return back()->with('success', "Training job #{$cancelled->id} cancelled.");
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin() === true, 403, 'Administrator access is required.');
    }
}
