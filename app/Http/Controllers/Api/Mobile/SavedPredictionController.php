<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Prediction;
use App\Models\SavedPrediction;
use App\Services\Mobile\MobileDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavedPredictionController extends Controller
{
    public function index(Request $request, MobileDataService $mobile): JsonResponse
    {
        $saved = SavedPrediction::query()
            ->with([
                'prediction.fixture.league',
                'prediction.fixture.homeTeam',
                'prediction.fixture.awayTeam',
                'prediction.market',
            ])
            ->whereBelongsTo($request->user())
            ->latest()
            ->get()
            ->filter(fn (SavedPrediction $item): bool => $item->prediction !== null
                && $mobile->canAccess($item->prediction, $request->user()))
            ->map(fn (SavedPrediction $item): array => [
                'id' => $item->id,
                'saved_at' => $item->created_at->toIso8601String(),
                'fixture' => $mobile->fixture($item->prediction->fixture, $request->user()),
                'prediction' => $mobile->prediction($item->prediction),
            ])
            ->values();

        return response()->json(['data' => $saved]);
    }

    public function toggle(
        Request $request,
        Prediction $prediction,
        MobileDataService $mobile,
    ): JsonResponse {
        $prediction->loadMissing('market');

        if (! $mobile->canAccess($prediction, $request->user())) {
            return response()->json([
                'message' => 'This prediction market requires a premium plan.',
            ], 403);
        }

        $saved = SavedPrediction::query()
            ->whereBelongsTo($request->user())
            ->whereBelongsTo($prediction)
            ->first();

        if ($saved) {
            $saved->delete();

            return response()->json([
                'data' => ['saved' => false, 'prediction_id' => $prediction->id],
            ]);
        }

        $created = SavedPrediction::create([
            'user_id' => $request->user()->id,
            'prediction_id' => $prediction->id,
        ]);

        return response()->json([
            'data' => [
                'saved' => true,
                'id' => $created->id,
                'prediction_id' => $prediction->id,
            ],
        ], 201);
    }

    public function destroy(Request $request, Prediction $prediction): JsonResponse
    {
        $request->user()
            ->savedPredictions()
            ->where('prediction_id', $prediction->id)
            ->delete();

        return response()->json(['message' => 'Prediction removed from saved items.']);
    }
}
