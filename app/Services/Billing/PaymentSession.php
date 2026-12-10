<?php

namespace App\Services\Billing;

class PaymentSession
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $gateway,
        public readonly string $reference,
        public readonly ?string $externalId,
        public readonly string $authorizationUrl,
        public readonly string $amount,
        public readonly string $currency,
        public readonly array $meta = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'gateway' => $this->gateway,
            'reference' => $this->reference,
            'external_id' => $this->externalId,
            'authorization_url' => $this->authorizationUrl,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'meta' => $this->meta,
        ];
    }
}
