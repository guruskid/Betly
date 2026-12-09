<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\Billing\PaystackService;
use App\Services\Billing\PlanAccessService;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __invoke(PlanAccessService $access): View
    {
        $user = auth()->user();

        return view('pricing.index', [
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'currentPlan' => $access->currentPlan($user),
            'subscription' => $access->activeSubscription($user),
            'paystackConfigured' => app(PaystackService::class)->isConfigured(),
        ]);
    }
}
