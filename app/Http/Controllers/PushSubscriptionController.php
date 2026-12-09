<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'url:http,https', 'max:2048'],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'string', 'min:16', 'max:512', 'regex:/^[A-Za-z0-9_-]+$/'],
            'keys.auth' => ['required', 'string', 'min:16', 'max:512', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        $subscription = $request->user()->pushSubscriptions()->updateOrCreate(
            ['endpoint' => $validated['endpoint']],
            [
                'public_key' => $validated['keys']['p256dh'],
                'auth_token' => $validated['keys']['auth'],
                'last_used_at' => now(),
            ],
        );

        return response()->json([
            'id' => $subscription->id,
            'endpoint' => $subscription->endpoint,
        ], 201);
    }

    public function destroy(Request $request, PushSubscription $pushSubscription): Response
    {
        abort_unless($pushSubscription->user_id === $request->user()->id, 404);

        $pushSubscription->delete();

        return response()->noContent();
    }
}
