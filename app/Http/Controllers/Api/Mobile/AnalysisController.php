<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Services\Prediction\PredictionAnalysisService;
use Illuminate\Http\JsonResponse;

class AnalysisController extends Controller
{
    public function __invoke(Fixture $fixture, PredictionAnalysisService $analysis): JsonResponse
    {
        $stored = $analysis->forFixture($fixture);

        if ($stored !== null) {
            return response()->json([
                'data' => $stored->toApiPayload() + ['available' => true],
            ]);
        }

        $queued = $analysis->request($fixture, priority: true);

        return response()->json([
            'data' => [
                'fixture_id' => $fixture->id,
                'status' => $queued ? 'pending' : 'unavailable',
                'available' => false,
                'queued' => $queued,
                'message' => $queued
                    ? 'The AI review is being prepared. Check back shortly.'
                    : 'No AI review is available for this fixture.',
            ],
        ], $queued ? 202 : 204);
    }
}
