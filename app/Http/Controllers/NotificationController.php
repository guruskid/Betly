<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:all,unread,read'],
            'type' => ['nullable', 'string', 'max:80'],
        ]);

        $status = $validated['status'] ?? 'all';
        $type = $validated['type'] ?? null;
        $user = $request->user();

        $query = $user->notifications()
            ->when($status === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($status === 'read', fn ($query) => $query->whereNotNull('read_at'))
            ->when($type, fn ($query) => $query->where('data->type', $type))
            ->latest();

        return view('dashboard.notifications.index', [
            'notifications' => $query->paginate(20)->withQueryString(),
            'status' => $status,
            'type' => $type,
            'unreadCount' => $user->unreadNotifications()->count(),
            'readCount' => $user->notifications()->whereNotNull('read_at')->count(),
            'totalCount' => $user->notifications()->count(),
            'types' => $user->notifications()
                ->select('data')
                ->get()
                ->map(fn ($notification): string => (string) data_get($notification->data, 'type', 'update'))
                ->unique()
                ->sort()
                ->values(),
        ]);
    }

    public function markRead(Request $request, string $notification): RedirectResponse
    {
        $request->user()
            ->notifications()
            ->whereKey($notification)
            ->firstOrFail()
            ->markAsRead();

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function destroy(Request $request, string $notification): RedirectResponse
    {
        $request->user()
            ->notifications()
            ->whereKey($notification)
            ->firstOrFail()
            ->delete();

        return back()->with('success', 'Notification deleted.');
    }

    public function destroyRead(Request $request): RedirectResponse
    {
        $deleted = $request->user()
            ->notifications()
            ->whereNotNull('read_at')
            ->delete();

        return back()->with('success', $deleted.' read notification'.($deleted === 1 ? '' : 's').' cleared.');
    }
}
