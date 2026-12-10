<?php

namespace App\Services\Billing;

use RuntimeException;

class PaymentGatewayManager
{
    /**
     * @param  array<int, PaymentGateway>  $gateways
     */
    public function __construct(private readonly array $gateways) {}

    /**
     * @return array<int, PaymentGateway>
     */
    public function available(): array
    {
        return array_values(array_filter(
            $this->gateways,
            fn (PaymentGateway $gateway): bool => $gateway->isConfigured(),
        ));
    }

    /**
     * Pick a configured gateway at random so customers never choose the
     * provider themselves. Every configured provider must offer the same flow.
     */
    public function pick(): PaymentGateway
    {
        $available = $this->available();

        if ($available === []) {
            throw new RuntimeException('No payment gateway is configured. Add Paystack or Bachs keys to enable card checkout.');
        }

        return $available[array_rand($available)];
    }

    public function find(string $name): PaymentGateway
    {
        foreach ($this->gateways as $gateway) {
            if ($gateway->name() === $name) {
                return $gateway;
            }
        }

        throw new RuntimeException("The {$name} payment gateway is not available.");
    }
}
