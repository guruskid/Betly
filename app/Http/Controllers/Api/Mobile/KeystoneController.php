<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Prediction\KeystoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KeystoneController extends Controller
{
    public function __invoke(Request $request, KeystoneService $keystone): JsonResponse
    {
        return response()->json([
            'data' => $keystone->board($request->user()),
        ]);
    }
}
