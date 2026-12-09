<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\Billing\PaystackService;
use App\Services\Billing\SubscriptionService;
use App\Services\IdempotencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class BillingController extends Controller
{
    public function checkout(Request $request, Plan $plan, PaystackService $paystack): RedirectResponse
    {
        if ($plan->isFree()) {
            return redirect()->route('pricing')->with('info', 'The Free plan is already available.');
        }

        if (! $paystack->isConfigured()) {
            return back()->with('error', 'Card checkout is not configured yet. Contact support or ask an administrator to activate your plan manually.');
        }

        try {
            $payment = $paystack->initialize($request->user(), $plan);
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->away($payment['authorization_url']);
    }

    public function callback(
        Request $request,
        PaystackService $paystack,
        SubscriptionService $subscriptions,
        IdempotencyService $idempotency,
    ): RedirectResponse {
        $reference = (string) $request->query('reference');

        if ($reference === '') {
            return redirect()->route('pricing')->with('error', 'Payment reference is missing.');
        }

        try {
            $payment = $paystack->verify($reference);
        } catch (Throwable $exception) {
            return redirect()->route('pricing')->with('error', $exception->getMessage());
        }

        if (($payment['status'] ?? null) !== 'success') {
            return redirect()->route('pricing')->with('error', 'Payment was not successful. No plan was activated.');
        }

        $metadata = $payment['metadata'] ?? [];
        $plan = Plan::find((int) ($metadata['plan_id'] ?? 0));
        $user = $request->user();

        if (! $plan || ! $user || (int) ($metadata['user_id'] ?? 0) !== $user->id) {
            return redirect()->route('pricing')->with('error', 'Payment verification did not match this account.');
        }

        $expectedAmount = (int) round((float) $plan->price * 100);
        $paidAmount = (int) ($payment['amount'] ?? 0);

        if ($paidAmount < $expectedAmount || ($payment['currency'] ?? $plan->currency) !== $plan->currency) {
            return redirect()->route('pricing')->with('error', 'Payment amount did not match the selected plan.');
        }

        $idempotency->execute(
            'billing:paystack-callback',
            $reference,
            ['user_id' => $user->id, 'plan_id' => $plan->id, 'amount' => $paidAmount],
            fn (): int => $subscriptions->activate($user, $plan, 'paystack', $reference, [
                'payment_reference' => $reference,
                'amount' => $paidAmount,
                'currency' => $payment['currency'] ?? $plan->currency,
            ])->id,
        );

        return redirect()->route('pricing')->with('success', 'Payment confirmed. Your '.$plan->name.' plan is active.');
    }
}
