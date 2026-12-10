<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,cancelled,expired,pending'],
        ]);

        $subscriptions = Subscription::query()
            ->with(['user', 'plan'])
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'plans' => Plan::where('is_active', true)->orderBy('sort_order')->get(),
            'filters' => $filters,
        ]);
    }

    public function grant(Request $request, SubscriptionService $subscriptions, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
        ]);

        $user = User::where('email', $validated['email'])->firstOrFail();
        $plan = Plan::findOrFail($validated['plan_id']);

        $subscription = $subscriptions->activate($user, $plan, 'manual', null, ['granted_by' => $request->user()->id]);
        $audit->record('subscription.granted', $subscription, null, $audit->snapshot($subscription), $request);

        return back()->with('success', $plan->name.' activated for '.$user->email.'.');
    }

    public function cancel(Request $request, Subscription $subscription, SubscriptionService $subscriptions, AuditService $audit): RedirectResponse
    {
        $before = $audit->snapshot($subscription);
        $subscriptions->cancel($subscription);
        $audit->record('subscription.cancelled', $subscription, $before, $audit->snapshot($subscription), $request);

        return back()->with('success', 'Subscription cancelled.');
    }
}
