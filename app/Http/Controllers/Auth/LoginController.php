<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginActivity;
use App\Models\User;
use App\Services\SessionSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(private readonly SessionSecurityService $sessions) {}

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login:'.Str::transliterate(Str::lower($credentials['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $this->recordLoginAttempt($request, $credentials['email'], false);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        if (! Auth::attempt($credentials, false)) {
            RateLimiter::hit($key, 60);
            $this->recordLoginAttempt($request, $credentials['email'], false);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        if ($request->user()->status !== 'active') {
            Auth::guard('web')->logout();
            RateLimiter::hit($key, 60);
            $this->recordLoginAttempt($request, $credentials['email'], false);

            throw ValidationException::withMessages([
                'email' => 'This account has been suspended. Contact support if you believe this is a mistake.',
            ]);
        }

        RateLimiter::clear($key);

        if ($request->user()->hasTwoFactorEnabled()) {
            $pendingUser = $request->user();

            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put('auth.two_factor', [
                'user_id' => $pendingUser->id,
                'remember' => false,
                'requested_at' => now()->timestamp,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        $this->sessions->claimWebSession($request, $request->user());
        $this->recordLoginAttempt($request, $credentials['email'], true);

        return redirect()->intended(route('dashboard'))->with('success', 'Welcome back, '.$request->user()->name.'.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'You have been signed out.');
    }

    private function recordLoginAttempt(Request $request, string $email, bool $successful): void
    {
        LoginActivity::create([
            'user_id' => User::where('email', $email)->value('id'),
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'successful' => $successful,
            'occurred_at' => now(),
        ]);
    }
}
