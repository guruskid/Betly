<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\MobileDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    /**
     * Register or refresh a native push token for the signed-in user.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'in:android,ios'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:40'],
        ]);

        $user = $request->user();
        $token = trim($validated['token']);

        // An FCM token identifies one install. Reassign it when a different
        // account signs in on that device so the previous account stops
        // receiving pushes meant for the new owner.
        MobileDevice::query()
            ->where('token', $token)
            ->where('user_id', '!=', $user->id)
            ->delete();

        $device = MobileDevice::query()->updateOrCreate(
            ['token' => $token],
            [
                'user_id' => $user->id,
                'platform' => $validated['platform'] ?? 'android',
                'device_name' => $validated['device_name'] ?? null,
                'app_version' => $validated['app_version'] ?? null,
                'last_used_at' => now(),
            ],
        );

        $this->pruneOldDevices($user->id);

        return response()->json([
            'data' => [
                'id' => $device->id,
                'platform' => $device->platform,
                'registered' => true,
            ],
        ], 201);
    }

    /**
     * Remove a push token, for example on sign-out or notification opt-out.
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        $deleted = $request->user()
            ->mobileDevices()
            ->where('token', trim($validated['token']))
            ->delete();

        return response()->json([
            'data' => ['unregistered' => $deleted > 0],
        ]);
    }

    private function pruneOldDevices(int $userId): void
    {
        $staleIds = MobileDevice::query()
            ->where('user_id', $userId)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->skip(10)
            ->take(50)
            ->pluck('id');

        if ($staleIds->isNotEmpty()) {
            MobileDevice::query()->whereIn('id', $staleIds)->delete();
        }
    }
}
