<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Mobile\MobileDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    public function __invoke(Request $request, MobileDataService $mobile): JsonResponse
    {
        return response()->json([
            'data' => [
                'fixtures' => $mobile->fixtures($request->user()),
                'history' => $mobile->history($request->user()),
                'stats' => $mobile->stats(),
                'announcements' => $mobile->announcements($request->user()),
                'model' => $mobile->model(),
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }
}
