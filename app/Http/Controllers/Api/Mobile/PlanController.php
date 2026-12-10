<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

class PlanController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Plan $plan): array => [
                'name' => $plan->name,
                'slug' => $plan->slug,
                'description' => $plan->description,
                'price' => (float) $plan->price,
                'currency' => $plan->currency,
                'period' => $plan->billing_period,
                'is_default' => $plan->is_default,
                'features' => $plan->features,
                'max_selections' => $plan->maxBuilderSelections(),
            ])
            ->values();

        return response()->json(['data' => $plans]);
    }
}
