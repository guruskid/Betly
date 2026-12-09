<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SafetyController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'jurisdiction' => ['nullable', 'string', 'max:5', 'regex:/^[A-Za-z-]{2,5}$/'],
            'play_reminder_minutes' => ['required', 'integer', Rule::in([0, 15, 30, 60, 120])],
            'risk_acknowledged' => ['required', 'accepted'],
        ]);

        $before = [
            'jurisdiction' => $request->user()->jurisdiction,
            'play_reminder_minutes' => $request->user()->play_reminder_minutes,
            'risk_acknowledged_at' => $request->user()->risk_acknowledged_at?->toISOString(),
        ];
        $request->user()->forceFill([
            'jurisdiction' => $validated['jurisdiction'] ? strtoupper($validated['jurisdiction']) : null,
            'play_reminder_minutes' => $validated['play_reminder_minutes'],
            'risk_acknowledged_at' => now(),
        ])->save();

        $this->audit($request, 'responsible_gambling.preferences_updated', $before, [
            'jurisdiction' => $request->user()->jurisdiction,
            'play_reminder_minutes' => $request->user()->play_reminder_minutes,
            'risk_acknowledged_at' => $request->user()->risk_acknowledged_at?->toISOString(),
        ]);

        return back()->with('success', 'Your responsible-play preferences have been updated.');
    }

    public function selfExclude(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'duration' => ['required', Rule::in(['1_day', '7_days', '30_days', '6_months', 'permanent'])],
            'risk_acknowledged' => ['required', 'accepted'],
        ]);
        $until = match ($validated['duration']) {
            '1_day' => now()->addDay(),
            '7_days' => now()->addDays(7),
            '30_days' => now()->addDays(30),
            '6_months' => now()->addMonths(6),
            'permanent' => now()->addYears(100),
        };
        $previous = $request->user()->self_excluded_until?->toISOString();

        $request->user()->forceFill([
            'self_excluded_until' => $until,
            'risk_acknowledged_at' => now(),
        ])->save();

        $this->audit($request, 'responsible_gambling.self_excluded', [
            'self_excluded_until' => $previous,
        ], [
            'self_excluded_until' => $until->toISOString(),
            'duration' => $validated['duration'],
        ]);

        return back()->with('success', 'Self-exclusion is active until '.$until->toDayDateTimeString().'.');
    }

    public function deactivateSelfExclusion(Request $request): RedirectResponse
    {
        $validated = $request->validate(['current_password' => ['required', 'string']]);
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The password is incorrect.']);
        }

        if (! $user->isSelfExcluded()) {
            throw ValidationException::withMessages(['self_exclusion' => 'There is no active self-exclusion to end.']);
        }

        if ($user->self_excluded_until->gt(now()->addYears(99))) {
            throw ValidationException::withMessages([
                'self_exclusion' => 'Permanent self-exclusion cannot be deactivated.',
            ]);
        }

        $previous = $user->self_excluded_until->toISOString();
        $user->forceFill(['self_excluded_until' => now()])->save();
        $this->audit($request, 'responsible_gambling.self_exclusion_deactivated', [
            'self_excluded_until' => $previous,
        ], [
            'self_excluded_until' => $user->self_excluded_until?->toISOString(),
        ]);

        return back()->with('success', 'Your temporary self-exclusion has ended.');
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(Request $request, string $action, ?array $before, ?array $after): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'before' => $before,
            'after' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
        ]);
    }
}
