<?php

namespace App\Services\Billing;

use App\Models\Subscription;

interface SubscriptionCancellationGateway
{
    public function cancelSubscription(Subscription $subscription): void;
}
