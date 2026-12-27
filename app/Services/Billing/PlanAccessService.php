<?php

namespace App\Services\Billing;

use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PlanAccessService
{
    /**
     * Request-scoped memo so a page that checks access per row does not run
     * the subscription and plan queries hundreds of times.
     *
     * Keyed by the `User` instance rather than the id: anything that changes a
     * plan and then hands over a refreshed model (a purchase, a test using
     * `fresh()`) resolves against the current state instead of a stale entry.
     *
     * @var \WeakMap<User, Subscription|null>|null
     */
    private ?\WeakMap $subscriptions = null;

    /** @var \WeakMap<User, Plan|null>|null */
    private ?\WeakMap $plans = null;

    private bool $guestPlanResolved = false;

    private ?Plan $guestPlan = null;

    public function activeSubscription(?User $user): ?Subscription
    {
        if (! $user) {
            return null;
        }

        $this->subscriptions ??= new \WeakMap;

        if ($this->subscriptions->offsetExists($user)) {
            return $this->subscriptions[$user];
        }

        return $this->subscriptions[$user] = Subscription::query()
            ->active()
            ->with('plan')
            ->where('user_id', $user->id)
            ->latest('starts_at')
            ->first();
    }

    public function currentPlan(?User $user): ?Plan
    {
        if (! $user) {
            if (! $this->guestPlanResolved) {
                $this->guestPlanResolved = true;
                $this->guestPlan = $this->defaultPlan();
            }

            return $this->guestPlan;
        }

        $this->plans ??= new \WeakMap;

        if ($this->plans->offsetExists($user)) {
            return $this->plans[$user];
        }

        return $this->plans[$user] = $this->activeSubscription($user)?->plan
            ?? $this->defaultPlan();
    }

    private function defaultPlan(): ?Plan
    {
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
            return PHP_INT_MAX;
        }

        return $this->currentPlan($user)?->maxBuilderSelections() ?? (int) config('plans.free_builder_limit', 3);
    }

    /**
     * Highest target total odds a member may ask the auto-pick builder for.
     */
    public function maxAutoPickTarget(?User $user): float
    {
        if ($user?->isAdmin() || $this->hasPremium($user)) {
            return (float) config('plans.auto_pick_premium_max_target', 50.0);
        }

        return (float) config('plans.auto_pick_free_max_target', 3.0);
    }

    public function canAutoPickTarget(float $targetOdds, ?User $user): bool
    {
        return $targetOdds <= $this->maxAutoPickTarget($user) + 0.0001;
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

    /**
     * Server-side analyzer access: Pro/admins always, free users for the
     * configured trial window only. Guests must sign in.
     *
     * @return array{
     *     allowed: bool,
     *     trial: bool,
     *     can_start: bool,
     *     reason: string,
     *     started_at: ?string,
     *     ends_at: ?string,
     *     days_left: ?int
     * }
     */
    public function analyzerAccess(?User $user): array
    {
        if ($user?->isAdmin() || $this->hasPremium($user)) {
            return [
                'allowed' => true,
                'trial' => false,
                'can_start' => false,
                'reason' => 'premium',
                'started_at' => null,
                'ends_at' => null,
                'days_left' => null,
            ];
        }

        if (! $user) {
            return [
                'allowed' => false,
                'trial' => false,
                'can_start' => false,
                'reason' => 'sign_in',
                'started_at' => null,
                'ends_at' => null,
                'days_left' => null,
            ];
        }

        $startedAt = $user->analyzer_trial_started_at;

        if ($startedAt === null) {
            $requiresVerification = (bool) config('plans.analyzer_trial_requires_verified_email', true);

            return [
                'allowed' => false,
                'trial' => false,
                'can_start' => ! $requiresVerification || $user->hasVerifiedEmail(),
                'reason' => ! $requiresVerification || $user->hasVerifiedEmail() ? 'trial_available' : 'verify_email',
                'started_at' => null,
                'ends_at' => null,
                'days_left' => null,
            ];
        }

        $endsAt = $startedAt->copy()->addDays(max(1, (int) config('plans.analyzer_trial_days', 3)));

        if ($endsAt->isFuture()) {
            return [
                'allowed' => true,
                'trial' => true,
                'can_start' => false,
                'reason' => 'trial_active',
                'started_at' => $startedAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'days_left' => max(0, (int) ceil(now()->diffInHours($endsAt, false) / 24)),
            ];
        }

        return [
            'allowed' => false,
            'trial' => false,
            'can_start' => false,
            'reason' => 'trial_expired',
            'started_at' => $startedAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
            'days_left' => 0,
        ];
    }

    public function startAnalyzerTrial(User $user): bool
    {
        if ($user->analyzer_trial_started_at !== null) {
            return false;
        }

        if ((bool) config('plans.analyzer_trial_requires_verified_email', true) && ! $user->hasVerifiedEmail()) {
            return false;
        }

        $user->forceFill(['analyzer_trial_started_at' => Carbon::now()])->save();

        return true;
    }

    public function canAccessPrediction(Prediction $prediction, ?User $user): bool
    {
        $prediction->loadMissing('market');

        return $prediction->market?->is_active === true
            && $this->canAccessMarket((string) $prediction->market->code, $user);
    }

    /**
     * @param  Collection<int, Prediction>  $predictions
     * @return Collection<int, Prediction>
     */
    public function accessiblePredictions(Collection $predictions, ?User $user): Collection
    {
        return $predictions
            ->filter(fn (Prediction $prediction): bool => $this->canAccessPrediction($prediction, $user))
            ->values();
    }

    public function bestAccessiblePrediction(Fixture $fixture, ?User $user): ?Prediction
    {
        $fixture->loadMissing(['predictions.market', 'recommendedPredictions.market']);

        $best = $fixture->bestPrediction();

        if ($best && $this->canAccessPrediction($best, $user)) {
            return $best;
        }

        $accessible = $this->accessiblePredictions(
            $fixture->predictions->filter(fn (Prediction $prediction): bool => $prediction->hasReliableData()),
            $user,
        );

        return $accessible->where('is_recommended', true)->sortByDesc('probability')->first()
            ?? $accessible->sortByDesc('probability')->first();
    }
}
