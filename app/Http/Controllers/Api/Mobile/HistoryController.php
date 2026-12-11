<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Mobile\MobileDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function __invoke(Request $request, MobileDataService $mobile): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        return response()->json([
            'data' => $mobile->history(
                $request->user(),
                isset($validated['limit']) ? (int) $validated['limit'] : null,
            ),
        ]);
    }
}
