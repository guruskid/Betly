<?php

namespace App\Services\Billing;

class PaymentResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly bool $successful,
        public readonly string $status,
        public readonly string $amount,
        public readonly string $currency,
        public readonly string $message,
        public readonly ?string $externalId = null,
        public readonly array $meta = [],
    ) {}

    public static function success(
        string $amount,
        string $currency,
        string $message = 'Payment confirmed.',
        ?string $externalId = null,
        array $meta = [],
    ): self {
        return new self(true, 'succeeded', $amount, $currency, $message, $externalId, $meta);
    }

    public static function failure(
        string $status,
        string $amount,
        string $currency,
        string $message,
        ?string $externalId = null,
        array $meta = [],
    ): self {
        return new self(false, $status, $amount, $currency, $message, $externalId, $meta);
    }

    public function isPending(): bool
    {
        return in_array($this->status, ['pending', 'processing', 'requires_action', 'requires_confirmation', 'requires_payment_method', 'open'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'successful' => $this->successful,
            'status' => $this->status,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'message' => $this->message,
            'external_id' => $this->externalId,
            'meta' => $this->meta,
        ];
    }
}
