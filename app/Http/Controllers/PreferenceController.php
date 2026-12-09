<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PreferenceController extends Controller
{
    public function edit(Request $request): View
    {
        return view('dashboard.preferences.edit', [
            'preferences' => $request->user()->notificationPreferences()->firstOrNew([], [
                'email_predictions' => true,
                'email_results' => true,
                'email_digest' => true,
                'push_predictions' => false,
                'push_results' => false,
                'responsible_play_reminders' => true,
                'digest_hour' => 8,
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email_predictions' => ['required', 'boolean'],
            'email_results' => ['required', 'boolean'],
            'email_digest' => ['required', 'boolean'],
            'push_predictions' => ['required', 'boolean'],
            'push_results' => ['required', 'boolean'],
            'responsible_play_reminders' => ['required', 'boolean'],
            'digest_hour' => ['required', 'integer', 'between:0,23'],
        ]);

        $request->user()->notificationPreferences()->updateOrCreate([], $validated);

        return back()->with('success', 'Notification preferences updated.');
    }
}
