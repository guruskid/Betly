<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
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

    public function update(Request $request): RedirectResponse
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

        foreach ($validated as $key => $value) {
            SystemSetting::put('ai.'.$key, (string) $value, 'integer', 'ai');
        }

        return back()->with('success', 'AI settings updated.');
    }

    public function train(TrainingDatasetBuilder $datasetBuilder, PredictionService $predictions): RedirectResponse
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

        return back()->with('success', "Model trained on {$result['samples']} matches. ".($result['message'] ?? ''));
    }

    public function generate(PredictionService $predictions): RedirectResponse
    {
        try {
            $result = $predictions->generateForUpcoming(96);
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Generated {$result['predictions']} prediction rows for {$result['fixtures']} fixtures.");
    }
}
