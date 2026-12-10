<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginActivity;
use App\Models\User;
use App\Services\SessionSecurityService;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function __construct(private readonly SessionSecurityService $sessions) {}

    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('auth.two_factor')) {
            return redirect('/login');
        }

        return view('auth.two-factor.challenge');
    }

    public function store(Request $request, TwoFactorAuthenticationService $twoFactor): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);
        $pending = $request->session()->get('auth.two_factor');

        if (! is_array($pending)
            || ! isset($pending['user_id'], $pending['requested_at'])
            || $pending['requested_at'] < now()->subMinutes(5)->timestamp) {
            $request->session()->forget('auth.two_factor');

            return redirect('/login')->with('error', 'Your sign-in session expired. Please sign in again.');
        }

        $user = User::find((int) $pending['user_id']);
        $key = 'two-factor:'.(int) $pending['user_id'].'|'.$request->ip();

        if (! $user || ! $user->hasTwoFactorEnabled() || $user->status !== 'active') {
            $request->session()->forget('auth.two_factor');

            return redirect('/login')->with('error', 'Your sign-in session is no longer valid.');
        }

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'Too many verification attempts. Please try again later.',
            ]);
        }

        $valid = $twoFactor->verifyCode($user->two_factor_secret, $validated['code']);

        if (! $valid) {
            $recovery = $twoFactor->verifyRecoveryCode($user->two_factor_recovery_codes ?? [], $validated['code']);
            $valid = $recovery['valid'];

            if ($valid) {
                $user->forceFill(['two_factor_recovery_codes' => $recovery['remaining']])->save();
            }
        }

        if (! $valid) {
            RateLimiter::hit($key, 60);
            $this->recordLogin($request, $user, false);

            throw ValidationException::withMessages(['code' => 'The authentication code is invalid.']);
        }

        RateLimiter::clear($key);
        Auth::guard('web')->login($user, false);
        $request->session()->forget('auth.two_factor');
        $request->session()->regenerate();
        $this->sessions->claimWebSession($request, $user);
        $this->recordLogin($request, $user, true);

        return redirect()->intended(route('dashboard'))->with('success', 'Welcome back, '.$user->name.'.');
    }

    private function recordLogin(Request $request, User $user, bool $successful): void
    {
        LoginActivity::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'successful' => $successful,
            'occurred_at' => now(),
        ]);
    }
}
