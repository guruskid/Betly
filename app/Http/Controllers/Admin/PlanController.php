<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => Plan::withCount('subscriptions')->orderBy('sort_order')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => new Plan]);
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $plan = Plan::create($this->validated($request));
        $audit->record('plan.created', $plan, null, $audit->snapshot($plan), $request);

        return redirect()->route('admin.plans.index')->with('success', 'Plan created.');
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan]);
    }

    public function update(Request $request, Plan $plan, AuditService $audit): RedirectResponse
    {
        $before = $audit->snapshot($plan);
        $plan->update($this->validated($request, $plan));
        $audit->record('plan.updated', $plan, $before, $audit->snapshot($plan), $request);

        return redirect()->route('admin.plans.index')->with('success', 'Plan updated.');
    }

    public function destroy(Request $request, Plan $plan, AuditService $audit): RedirectResponse
    {
        if ($plan->subscriptions()->exists() || $plan->is_default) {
            return back()->with('error', 'This plan has subscriptions or is the default plan.');
        }

        $before = $audit->snapshot($plan);
        $audit->record('plan.deleted', $plan, $before, null, $request);
        $plan->delete();

        return redirect()->route('admin.plans.index')->with('success', 'Plan deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80', 'alpha_dash', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_period' => ['required', 'in:forever,weekly,monthly,yearly'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'max_builder_selections' => ['required', 'integer', 'min:1', 'max:20'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'advanced_markets' => ['nullable', 'boolean'],
            'value_bets' => ['nullable', 'boolean'],
            'full_history' => ['nullable', 'boolean'],
            'paystack_plan_code' => ['nullable', 'string', 'max:191'],
            'bachs_product_id' => ['nullable', 'string', 'max:191'],
        ]);

        if ($request->boolean('is_default')) {
            Plan::query()->where('id', '!=', $plan?->id)->update(['is_default' => false]);
        }

        $data['slug'] = $data['slug'] ?: Str::slug($data['name']);
        $data['is_active'] = $request->boolean('is_active');
        $data['is_default'] = $request->boolean('is_default');
        $data['features'] = [
            'advanced_markets' => $request->boolean('advanced_markets'),
            'value_bets' => $request->boolean('value_bets'),
            'full_history' => $request->boolean('full_history'),
            'max_builder_selections' => (int) $data['max_builder_selections'],
        ];

        $gatewayPriceIds = $plan?->gateway_price_ids ?? [];

        foreach (['paystack' => 'paystack_plan_code', 'bachs' => 'bachs_product_id'] as $gateway => $field) {
            $value = $data[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $gatewayPriceIds[$gateway] = trim($value);
            } else {
                unset($gatewayPriceIds[$gateway]);
            }
        }

        $data['gateway_price_ids'] = $gatewayPriceIds;
        $data['provider_price_id'] = $gatewayPriceIds['paystack'] ?? null;

        unset(
            $data['advanced_markets'],
            $data['value_bets'],
            $data['full_history'],
            $data['max_builder_selections'],
            $data['paystack_plan_code'],
            $data['bachs_product_id'],
        );

        return $data;
    }
}
