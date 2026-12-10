<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\LoginActivity;
use App\Models\MobileAccessToken;
use App\Models\MobileAuthChallenge;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $this->recordLoginAttempt($request, $validated['email'], null, false);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        if ($user->status !== 'active') {
            $this->recordLoginAttempt($request, $user->email, $user, false);

            return response()->json([
                'message' => 'This account is suspended.',
                'errors' => ['email' => ['This account is suspended. Contact support if this is unexpected.']],
            ], 403);
        }

        $deviceName = $validated['device_name'] ?? Str::limit((string) $request->userAgent(), 120, '');

        if ($user->hasTwoFactorEnabled()) {
            $challengeId = 'mch_'.bin2hex(random_bytes(32));
            MobileAuthChallenge::whereBelongsTo($user)->delete();
            $challenge = $user->mobileAuthChallenges()->create([
                'challenge_hash' => hash('sha256', $challengeId),
                'expires_at' => now()->addMinutes((int) config('mobile.challenge_ttl_minutes', 5)),
            ]);

            return response()->json([
                'message' => 'Two-factor authentication is required.',
                'two_factor_required' => true,
                'challenge_id' => $challengeId,
                'expires_at' => $challenge->expires_at->toIso8601String(),
            ], 202);
        }

        return $this->tokenResponse($request, $user, $deviceName);
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'device_name' => ['nullable', 'string', 'max:120'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
        ]);

        $memberRole = Role::where('slug', Role::USER)->first();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role_id' => $memberRole?->id,
            'timezone' => $validated['timezone'] ?? 'Africa/Lagos',
            'status' => 'active',
        ]);
        $user->notificationPreferences()->create();

        event(new Registered($user));

        $deviceName = $validated['device_name'] ?? Str::limit((string) $request->userAgent(), 120, '');

        return $this->tokenResponse($request, $user, $deviceName);
    }

    public function twoFactor(
        Request $request,
        TwoFactorAuthenticationService $twoFactor,
    ): JsonResponse {
        $validated = $request->validate([
            'challenge_id' => ['required', 'string', 'max:200'],
            'code' => ['required', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $challengeHash = hash('sha256', $validated['challenge_id']);

        return DB::transaction(function () use ($request, $validated, $challengeHash, $twoFactor): JsonResponse {
            $challenge = MobileAuthChallenge::query()
                ->with('user')
                ->where('challenge_hash', $challengeHash)
                ->lockForUpdate()
                ->first();

            if (! $challenge || $challenge->expires_at->isPast() || ! $challenge->user || $challenge->user->status !== 'active') {
                $challenge?->delete();

                throw ValidationException::withMessages([
                    'challenge_id' => 'This sign-in challenge is invalid or has expired.',
                ]);
            }

            $user = $challenge->user;

            if (! $user->hasTwoFactorEnabled()) {
                $challenge->delete();

                throw ValidationException::withMessages([
                    'challenge_id' => 'Two-factor authentication is no longer enabled for this account.',
                ]);
            }

            $valid = $twoFactor->verifyCode($user->two_factor_secret, $validated['code']);

            if (! $valid) {
                $recovery = $twoFactor->verifyRecoveryCode(
                    $user->two_factor_recovery_codes ?? [],
                    $validated['code'],
                );
                $valid = $recovery['valid'];

                if ($valid) {
                    $user->forceFill(['two_factor_recovery_codes' => $recovery['remaining']])->save();
                }
            }

            if (! $valid) {
                $this->recordLoginAttempt($request, $user->email, $user, false);

                throw ValidationException::withMessages([
                    'code' => 'The authentication code is invalid.',
                ]);
            }

            $challenge->delete();
            $deviceName = $validated['device_name'] ?? Str::limit((string) $request->userAgent(), 120, '');

            return $this->tokenResponse($request, $user, $deviceName);
        });
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var MobileAccessToken $token */
        $token = $request->attributes->get('mobile_access_token');
        $token->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    private function tokenResponse(Request $request, User $user, string $deviceName): JsonResponse
    {
        $plainToken = 'predit_'.bin2hex(random_bytes(32));
        $expiresAt = now()->addDays(max(1, (int) config('mobile.access_token_ttl_days', 30)));

        MobileAccessToken::whereBelongsTo($user)->where('expires_at', '<=', now())->delete();
        $user->mobileAccessTokens()->create([
            'token_hash' => hash('sha256', $plainToken),
            'name' => $deviceName === '' ? 'Mobile app' : $deviceName,
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
        ]);
        $tokenIdsToKeep = $user->mobileAccessTokens()
            ->latest('created_at')
            ->latest('id')
            ->limit(max(1, (int) config('mobile.max_access_tokens', 10)))
            ->pluck('id');
        $user->mobileAccessTokens()->whereNotIn('id', $tokenIdsToKeep)->delete();

        $user->forceFill(['last_login_at' => now()])->save();
        $this->recordLoginAttempt($request, $user->email, $user, true);

        return response()->json([
            'message' => 'Signed in.',
            'token_type' => 'Bearer',
            'access_token' => $plainToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'timezone' => $user->timezone,
        ];
    }

    private function recordLoginAttempt(
        Request $request,
        string $email,
        ?User $user,
        bool $successful,
    ): void {
        LoginActivity::create([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'successful' => $successful,
            'occurred_at' => now(),
        ]);
    }
}
