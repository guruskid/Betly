<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Services\Mobile\MobileDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixtureController extends Controller
{
    public function index(Request $request, MobileDataService $mobile): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'data' => $mobile->fixtures(
                $request->user(),
                isset($validated['limit']) ? (int) $validated['limit'] : null,
            ),
        ]);
    }

    public function show(Request $request, Fixture $fixture, MobileDataService $mobile): JsonResponse
    {
        return response()->json([
            'data' => $mobile->fixture($fixture, $request->user(), true),
        ]);
    }

    /**
     * Lightweight feed for the live scoreboard. Polling this instead of the
     * full bootstrap keeps the mobile refresh cheap while a match is in play.
     */
    public function live(Request $request, MobileDataService $mobile): JsonResponse
    {
        return response()->json([
            'data' => $mobile->liveFixtures($request->user()),
        ]);
    }
}
