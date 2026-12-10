<?php

namespace App\Services\Billing;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\User;

interface PaymentGateway
{
    public function name(): string;

    public function isConfigured(): bool;

    public function initialize(
        User $user,
        Plan $plan,
        string $reference,
        string $successUrl,
        string $cancelUrl,
    ): PaymentSession;

    public function verify(PaymentCheckout $checkout): PaymentResult;
}
