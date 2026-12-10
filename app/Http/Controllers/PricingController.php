<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\Billing\PaymentGatewayManager;
use App\Services\Billing\PlanAccessService;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __invoke(PlanAccessService $access, PaymentGatewayManager $gateways): View
    {
        $user = auth()->user();

        return view('pricing.index', [
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'currentPlan' => $access->currentPlan($user),
            'subscription' => $access->activeSubscription($user),
            'checkoutConfigured' => $gateways->available() !== [],
        ]);
    }
}
