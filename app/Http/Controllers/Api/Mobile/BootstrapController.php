<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Mobile\MobileDataService;
use App\Services\Prediction\KeystoneService;
use App\Support\SportCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    public function __invoke(
        Request $request,
        MobileDataService $mobile,
        KeystoneService $keystone,
    ): JsonResponse {
        $user = $request->user();

        // The prediction feed is intentionally limited to fixtures that have
        // not started. Live matches are appended so the scoreboard and the
        // pulsing header shortcut have data on the first paint, but the live
        // board still polls the dedicated endpoint for the full set.
        $fixtures = array_merge(
            $mobile->fixtures($user),
            $mobile->liveFixtures(
                $user,
                (int) config('mobile.bootstrap_live_fixture_limit', 60),
            ),
        );

        return response()->json([
            'data' => [
                'fixtures' => $fixtures,
                'leagues' => $mobile->leagues(),
                'sports' => SportCatalog::options(),
                'markets' => $mobile->markets(),
                'history' => $mobile->history($request->user()),
                'keystone' => $keystone->board($user),
                'stats' => $mobile->stats(),
                'announcements' => $mobile->announcements($request->user()),
                'model' => $mobile->model(),
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }
}
