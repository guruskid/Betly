<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\SessionSecurityService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct(private readonly SessionSecurityService $sessions) {}

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['nullable', 'string', 'min:3', 'max:40', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'timezone' => ['nullable', 'string', 'max:64'],
            'terms' => ['accepted'],
        ]);

        $memberRole = Role::where('slug', Role::USER)->first();

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'] ?? null,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role_id' => $memberRole?->id,
            'timezone' => $validated['timezone'] ?? 'Africa/Lagos',
            'status' => 'active',
        ]);
        $user->notificationPreferences()->create();

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();
        $this->sessions->claimWebSession($request, $user);

        return redirect()->route('dashboard')->with('success', 'Account created. Check your email to verify your address.');
    }
}
