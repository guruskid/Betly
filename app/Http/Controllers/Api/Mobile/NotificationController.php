<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\NotificationAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationAccessService $visible): JsonResponse
    {
        $user = $request->user();
        $notifications = $visible->filter(
            $user->notifications()->latest()->limit(100)->get(),
            $user,
        )->map(fn ($notification): array => [
            'id' => $notification->id,
            'type' => $notification->type,
            'data' => $notification->data,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at->toIso8601String(),
        ]);

        return response()->json([
            'data' => $notifications,
            'meta' => [
                'unread_count' => $visible->filter($user->unreadNotifications()->get(), $user)->count(),
            ],
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'push_enabled' => ['required', 'boolean'],
        ]);

        $preferences = $request->user()->notificationPreferences()->firstOrCreate([]);
        $preferences->update([
            'push_predictions' => (bool) $validated['push_enabled'],
            'push_results' => (bool) $validated['push_enabled'],
        ]);

        return response()->json([
            'data' => ['push_enabled' => (bool) $preferences->push_predictions],
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return response()->json([
            'data' => [
                'id' => $item->id,
                'read_at' => $item->read_at->toIso8601String(),
            ],
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $count = $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['data' => ['updated' => $count]]);
    }
}
