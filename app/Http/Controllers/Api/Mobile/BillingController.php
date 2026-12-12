<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\PaymentCheckout;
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

        $activeSubscription = $this->billing->activeSubscriptionFor($request->user());

        if ($activeSubscription && (int) $activeSubscription->plan_id === (int) $plan->id) {
            return response()->json([
                'message' => "You are already on the {$plan->name} plan.",
                'errors' => ['plan' => ["You are already on the {$plan->name} plan."]],
            ], 409);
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
                $this->publicUrl('billing.mobile.success'),
                $this->publicUrl('billing.mobile.cancel'),
            );
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json([
            'data' => [
                'reference' => $checkout->reference,
                'authorization_url' => $checkout->authorization_url,
                'success_url' => $this->publicUrl('billing.mobile.success'),
                'cancel_url' => $this->publicUrl('billing.mobile.cancel'),
                'amount' => (float) $checkout->amount,
                'currency' => $checkout->currency,
                'plan' => [
                    'name' => $plan->name,
                    'slug' => $plan->slug,
                ],
            ],
        ], 201);
    }

    public function transactions(Request $request): JsonResponse
    {
        $transactions = PaymentCheckout::query()
            ->with('plan')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (PaymentCheckout $checkout): array => $this->transactionPayload($checkout))
            ->values();

        return response()->json(['data' => $transactions]);
    }

    private function publicUrl(string $route): string
    {
        return rtrim((string) config('app.url'), '/').route($route, [], false);
    }

    /**
     * @return array<string, mixed>
     */
    private function transactionPayload(PaymentCheckout $checkout): array
    {
        return [
            'id' => $checkout->id,
            'reference' => $checkout->reference,
            'plan' => $checkout->plan?->name,
            'amount' => (float) $checkout->amount,
            'currency' => $checkout->currency,
            'gateway' => $checkout->gateway,
            'status' => $checkout->status,
            'created_at' => $checkout->created_at?->toIso8601String(),
            'completed_at' => $checkout->completed_at?->toIso8601String(),
        ];
    }

    public function cancelSubscription(Request $request, PlanAccessService $access): JsonResponse
    {
        try {
            $subscription = $this->billing->cancelAtPeriodEnd($request->user());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Could not turn off auto-renew. Please try again or contact support.',
            ], 503);
        }

        if (! $subscription) {
            return response()->json(['message' => 'There is no active paid subscription to cancel.'], 404);
        }

        return response()->json([
            'data' => [
                'cancel_at_period_end' => true,
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'message' => 'Auto-renew is off. Your access continues until the end of the paid period.',
                'user' => $this->userPayload($request->user()->fresh(), $access),
            ],
        ]);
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
