<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\Prediction\PredictionService;
use App\Services\Prediction\TrainingDatasetBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiSettingsController extends Controller
{
    public function index(PredictionService $predictions): View
    {
        return view('admin.ai.index', [
            'health' => $predictions->engineHealth(),
            'model' => $predictions->engineModelInfo(),
            'settings' => [
                'minimum_probability' => SystemSetting::get('ai.minimum_probability', 40),
                'high_confidence' => SystemSetting::get('ai.high_confidence', 70),
                'medium_confidence' => SystemSetting::get('ai.medium_confidence', 45),
                'experimental_notice' => SystemSetting::get('ai.experimental_notice'),
                'last_run_at' => SystemSetting::get('ai.last_run_at'),
                'last_model_version' => SystemSetting::get('ai.last_model_version'),
                'last_trained_at' => SystemSetting::get('ai.last_trained_at'),
                'last_training_samples' => SystemSetting::get('ai.last_training_samples'),
                'last_error' => SystemSetting::get('ai.last_error'),
            ],
        ]);
    }

    public function update(Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'minimum_probability' => ['required', 'integer', 'min:1', 'max:99'],
            'high_confidence' => ['required', 'integer', 'min:1', 'max:100'],
            'medium_confidence' => ['required', 'integer', 'min:1', 'max:99'],
            'experimental_notice' => ['required', 'string', 'max:500'],
        ]);

        if ((int) $validated['medium_confidence'] >= (int) $validated['high_confidence']) {
            return back()->with('error', 'Medium confidence must be below high confidence.');
        }

        $before = collect(array_keys($validated))
            ->mapWithKeys(fn (string $key): array => [$key => SystemSetting::get('ai.'.$key)])
            ->all();

        foreach ($validated as $key => $value) {
            SystemSetting::put('ai.'.$key, (string) $value, 'integer', 'ai');
        }

        $audit->record('ai.settings_updated', null, $before, $validated, $request);

        return back()->with('success', 'AI settings updated.');
    }

    public function train(Request $request, TrainingDatasetBuilder $datasetBuilder, PredictionService $predictions, AuditService $audit): RedirectResponse
    {
        $dataset = $datasetBuilder->build();

        if (count($dataset['matches']) < 20) {
            return back()->with('error', 'At least 20 finished matches are required to train.');
        }

        try {
            $result = $predictions->train($dataset['matches'], $dataset['demo'] ? 'demo dataset' : 'provider dataset');
        } catch (\Throwable $exception) {
            return back()->with('error', 'Training failed: '.$exception->getMessage());
        }

        $audit->record('ai.model_trained', null, null, [
            'samples' => $result['samples'],
            'message' => $result['message'] ?? null,
            'source' => $dataset['demo'] ? 'demo dataset' : 'provider dataset',
        ], $request);

        return back()->with('success', "Model trained on {$result['samples']} matches. ".($result['message'] ?? ''));
    }

    public function generate(Request $request, PredictionService $predictions, AuditService $audit): RedirectResponse
    {
        try {
            $result = $predictions->generateForUpcoming(96);
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $audit->record('ai.predictions_generated', null, null, [
            'fixtures' => $result['fixtures'],
            'predictions' => $result['predictions'],
        ], $request);

        return back()->with('success', "Generated {$result['predictions']} prediction rows for {$result['fixtures']} fixtures.");
    }
}
