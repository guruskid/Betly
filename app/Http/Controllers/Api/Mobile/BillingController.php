<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentGatewayManager;
use App\Services\Billing\PlanAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan' => ['required', 'string', 'max:120'],
        ]);

        $plan = Plan::query()
            ->where('slug', $validated['plan'])
            ->where('is_active', true)
            ->first();

        if (! $plan) {
            return response()->json([
                'message' => 'That plan is not available.',
                'errors' => ['plan' => ['That plan is not available.']],
            ], 422);
        }

        if ($plan->isFree()) {
            return response()->json([
                'message' => 'The Free plan does not need a payment.',
                'errors' => ['plan' => ['The Free plan does not need a payment.']],
            ], 422);
        }

        if ($this->gateways->available() === []) {
            return response()->json([
                'message' => 'Card checkout is not configured yet. Please try again later.',
            ], 503);
        }

        try {
            $checkout = $this->billing->start(
                $request->user(),
                $plan,
                route('billing.mobile.success'),
                route('billing.mobile.cancel'),
            );
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json([
            'data' => [
                'reference' => $checkout->reference,
                'authorization_url' => $checkout->authorization_url,
                'success_url' => route('billing.mobile.success'),
                'cancel_url' => route('billing.mobile.cancel'),
                'amount' => (float) $checkout->amount,
                'currency' => $checkout->currency,
                'plan' => [
                    'name' => $plan->name,
                    'slug' => $plan->slug,
                ],
            ],
        ], 201);
    }

    public function verify(
        Request $request,
        string $reference,
        PlanAccessService $access,
    ): JsonResponse {
        $checkout = $this->billing->findForUser($request->user(), $reference);

        if (! $checkout) {
            return response()->json(['message' => 'That payment reference was not found.'], 404);
        }

        try {
            $result = $this->billing->verify($checkout);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json([
            'data' => [
                'successful' => $result->successful,
                'status' => $result->status,
                'message' => $result->message,
                'pending' => $result->isPending(),
                'user' => $this->userPayload($request->user()->fresh(), $access),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user, PlanAccessService $access): array
    {
        $plan = $access->currentPlan($user);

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
            'plan' => [
                'name' => $plan?->name ?? 'Free',
                'slug' => $plan?->slug,
                'premium' => $access->hasPremium($user),
            ],
        ];
    }
}
