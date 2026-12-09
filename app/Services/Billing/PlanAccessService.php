<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

class PlanAccessService
{
    public function activeSubscription(?User $user): ?Subscription
    {
        if (! $user) {
            return null;
        }

        return Subscription::query()
            ->active()
            ->with('plan')
            ->where('user_id', $user->id)
            ->latest('starts_at')
            ->first();
    }

    public function currentPlan(?User $user): ?Plan
    {
        $subscription = $this->activeSubscription($user);

        if ($subscription?->plan) {
            return $subscription->plan;
        }

        return Plan::query()->where('is_active', true)->where('is_default', true)->first()
            ?? Plan::query()->where('is_active', true)->where('price', 0)->first();
    }

    public function hasPremium(?User $user): bool
    {
        if ($user?->isAdmin()) {
            return true;
        }

        return (bool) $this->currentPlan($user)?->hasFeature('advanced_markets');
    }

    public function canAccessMarket(string $marketCode, ?User $user): bool
    {
        if ($user?->isAdmin() || $this->hasPremium($user)) {
            return true;
        }

        return in_array($marketCode, config('plans.free_markets', []), true);
    }

    public function canAccessValueBets(?User $user): bool
    {
        return $user?->isAdmin() || (bool) $this->currentPlan($user)?->hasFeature('value_bets');
    }

    public function maxBuilderSelections(?User $user): int
    {
        if ($user?->isAdmin()) {
            return 20;
        }

        return $this->currentPlan($user)?->maxBuilderSelections() ?? (int) config('plans.free_builder_limit', 3);
    }

    /**
     * Markets a free user sees locked. Premium users see all.
     *
     * @return array<int, string>
     */
    public function lockedMarketCodes(?User $user): array
    {
        if ($this->hasPremium($user)) {
            return [];
        }

        return config('plans.preview_markets', []);
    }

    public function planLabel(?User $user): string
    {
        return $this->currentPlan($user)?->name ?? 'Free';
    }
}
