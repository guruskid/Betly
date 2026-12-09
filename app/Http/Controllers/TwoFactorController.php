<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TwoFactorController extends Controller
{
    public function setup(Request $request, TwoFactorAuthenticationService $twoFactor): View|JsonResponse
    {
        $secret = $twoFactor->generateSecret();
        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        $otpauthUri = $twoFactor->generateOtpAuthUri($request->user()->email, $secret);

        if ($request->expectsJson()) {
            return response()->json(['secret' => $secret, 'otpauth_uri' => $otpauthUri]);
        }

        return view('auth.two-factor.setup', compact('secret', 'otpauthUri'));
    }

    public function enable(Request $request, TwoFactorAuthenticationService $twoFactor): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'code' => ['required', 'string', 'size:6'],
        ]);
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The password is incorrect.']);
        }

        if (! $user->two_factor_secret || ! $twoFactor->verifyCode($user->two_factor_secret, $validated['code'])) {
            throw ValidationException::withMessages(['code' => 'The authentication code is invalid.']);
        }

        $recoveryCodes = $twoFactor->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $twoFactor->hashRecoveryCodes($recoveryCodes),
        ])->save();

        $this->audit($request, 'two_factor.enabled');

        if ($request->expectsJson()) {
            return response()->json(['enabled' => true, 'recovery_codes' => $recoveryCodes]);
        }

        return back()
            ->with('success', 'Two-factor authentication is enabled. Store your recovery codes somewhere safe.')
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    public function disable(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate(['current_password' => ['required', 'string']]);
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The password is incorrect.']);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->audit($request, 'two_factor.disabled');

        if ($request->expectsJson()) {
            return response()->json(['enabled' => false]);
        }

        return back()->with('success', 'Two-factor authentication is disabled.');
    }

    private function audit(Request $request, string $action): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
        ]);
    }
}
