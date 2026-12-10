<?php

namespace App\Http\Controllers;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function checkout(Request $request, Plan $plan): RedirectResponse
    {
        if ($plan->isFree()) {
            return redirect()->route('pricing')->with('info', 'The Free plan is already available.');
        }

        if ($this->gateways->available() === []) {
            return back()->with('error', 'Card checkout is not configured yet. Contact support or ask an administrator to activate your plan manually.');
        }

        try {
            $checkout = $this->billing->start(
                $request->user(),
                $plan,
                route('billing.callback'),
                route('pricing'),
            );
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $exception->getMessage());
        }

        return redirect()->away($checkout->authorization_url);
    }

    public function callback(Request $request): RedirectResponse
    {
        $reference = (string) $request->query('reference');
        $externalId = (string) $request->query('checkout_id');

        $checkout = $reference !== ''
            ? PaymentCheckout::query()->with('plan')->where('reference', $reference)->first()
            : ($externalId !== ''
                ? $this->billing->findByExternalId($externalId)
                : null);

        if (! $checkout) {
            return redirect()->route('pricing')->with('error', 'Payment reference is missing or unknown.');
        }

        $user = $request->user();

        if (! $user || $checkout->user_id !== $user->id) {
            return redirect()->route('pricing')->with('error', 'Payment verification did not match this account.');
        }

        try {
            $result = $this->billing->verify($checkout);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('pricing')->with('error', $exception->getMessage());
        }

        if (! $result->successful) {
            return redirect()->route('pricing')->with('error', $result->message);
        }

        return redirect()->route('pricing')->with('success', $result->message);
    }
}
