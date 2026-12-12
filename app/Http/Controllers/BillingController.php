<?php

namespace App\Http\Controllers;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function checkout(Request $request, Plan $plan): RedirectResponse
    {
        if (! $plan->is_active) {
            return redirect()->route('pricing')->with('error', 'That plan is no longer available.');
        }

        $subscription = $this->billing->activeSubscriptionFor($request->user());

        if ($plan->isFree()) {
            if (! $subscription) {
                return redirect()->route('pricing')->with('info', 'The Free plan is already available.');
            }

            try {
                $cancelled = $this->billing->cancelAtPeriodEnd($request->user());
            } catch (Throwable $exception) {
                report($exception);

                return redirect()->route('pricing')->with('error', 'Could not schedule the switch to Free. Please try again or contact support.');
            }

            if (! $cancelled) {
                return redirect()->route('pricing')->with('info', 'There is no active paid subscription to change.');
            }

            $endsAt = $cancelled->ends_at?->format('d M Y H:i');

            return redirect()->route('pricing')->with('success', $endsAt
                ? "Your {$cancelled->plan?->name} plan will switch to Free on {$endsAt}. You keep full access until then."
                : 'Your subscription has been switched to Free.');
        }

        if ($subscription && (int) $subscription->plan_id === (int) $plan->id) {
            return redirect()->route('pricing')->with('info', "You are already on the {$plan->name} plan.");
        }

        if ($this->gateways->available() === []) {
            return back()->with('error', 'Card checkout is not configured yet. Contact support or ask an administrator to activate your plan manually.');
        }

        try {
            $checkout = $this->billing->start(
                $request->user(),
                $plan,
                $this->publicUrl('billing.callback'),
                $this->publicUrl('pricing'),
            );
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $exception->getMessage());
        }

        return redirect()->away($checkout->authorization_url);
    }

    public function confirm(Request $request, Plan $plan): View|RedirectResponse
    {
        if (! $plan->is_active || $plan->isFree()) {
            return redirect()->route('pricing')->with('error', 'That plan is not available for a paid switch.');
        }

        $subscription = $this->billing->activeSubscriptionFor($request->user());

        if (! $subscription) {
            return redirect()->route('pricing')->with('info', 'Choose a plan to continue.');
        }

        if ((int) $subscription->plan_id === (int) $plan->id) {
            return redirect()->route('pricing')->with('info', "You are already on the {$plan->name} plan.");
        }

        if ($this->gateways->available() === []) {
            return redirect()->route('pricing')->with('error', 'Card checkout is not configured yet. Contact support to change plans.');
        }

        $subscription->loadMissing('plan');

        return view('billing.confirm', [
            'plan' => $plan,
            'subscription' => $subscription,
            'currentPlan' => $subscription->plan,
            'changeType' => (float) $plan->price >= (float) $subscription->plan->price ? 'Upgrade' : 'Downgrade',
        ]);
    }

    /**
     * Build gateway return URLs from APP_URL rather than the current request
     * host, so a checkout opened through localhost still redirects to the
     * public tunnel or production domain.
     */
    private function publicUrl(string $route): string
    {
        return rtrim((string) config('app.url'), '/').route($route, [], false);
    }

    public function cancelSubscription(Request $request): RedirectResponse
    {
        try {
            $subscription = $this->billing->cancelAtPeriodEnd($request->user());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Could not turn off auto-renew. Please try again or contact support.');
        }

        if (! $subscription) {
            return back()->with('info', 'There is no active paid subscription to cancel.');
        }

        $endsAt = $subscription->ends_at?->format('d M Y H:i');

        return back()->with('success', $endsAt
            ? "Auto-renew is off. Your {$subscription->plan?->name} access continues until {$endsAt}."
            : 'Auto-renew is off.');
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

        return redirect()
            ->route('dashboard.transactions', ['highlight' => $checkout->reference])
            ->with('success', $result->message);
    }
}
