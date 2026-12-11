<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlanAccessService;
use App\Services\SessionSecurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function __invoke(Request $request, PlanAccessService $access): JsonResponse
    {
        return response()->json([
            'data' => $this->profilePayload($request->user(), $access),
        ]);
    }

    public function update(Request $request, PlanAccessService $access): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => [
                'nullable',
                'string',
                'min:3',
                'max:40',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($user->id),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'timezone' => ['required', 'timezone:all'],
        ]);
        $emailChanged = $validated['email'] !== $user->email;

        $user->fill($validated);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json([
            'message' => $emailChanged
                ? 'Profile updated. Check your new email address for a verification link.'
                : 'Profile updated.',
            'data' => $this->profilePayload($user, $access),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $user->update(['password' => $validated['password']]);
        app(SessionSecurityService::class)->revokeMobileTokens(
            $user,
            $request->attributes->get('mobile_access_token')->id,
            'password_changed',
        );

        return response()->json(['message' => 'Password changed successfully.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'confirmation' => ['required', 'in:DELETE'],
        ]);
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $user->mobileAccessTokens()->delete();
        $user->mobileAuthChallenges()->delete();
        $user->forceFill(['status' => 'inactive'])->save();
        $user->delete();

        return response()->json(['message' => 'Your account has been deactivated.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function profilePayload($user, PlanAccessService $access): array
    {
        $plan = $access->currentPlan($user);
        $subscription = $access->activeSubscription($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'timezone' => $user->timezone,
            'status' => $user->status,
            'email_verified' => $user->hasVerifiedEmail(),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'push_enabled' => (bool) ($user->notificationPreferences?->push_predictions ?? false),
            'plan' => [
                'name' => $plan?->name ?? 'Free',
                'slug' => $plan?->slug,
                'premium' => $access->hasPremium($user),
                'auto_renew' => (bool) $subscription?->auto_renew,
                'cancel_at_period_end' => (bool) $subscription?->cancel_at_period_end,
                'ends_at' => $subscription?->ends_at?->toIso8601String(),
            ],
        ];
    }
}
