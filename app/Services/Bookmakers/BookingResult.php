<?php

namespace App\Services\Bookmakers;

use App\Enums\BookingCodeStatus;
use Illuminate\Support\Carbon;

final class BookingResult
{
    /**
     * @param  array<string, mixed>  $requestPayload
     * @param  array<string, mixed>  $responsePayload
     */
    public function __construct(
        public readonly BookingCodeStatus $status,
        public readonly ?string $code,
        public readonly string $message,
        public readonly array $requestPayload = [],
        public readonly array $responsePayload = [],
        public readonly ?Carbon $expiresAt = null,
    ) {}

    public static function manual(string $message, array $requestPayload = []): self
    {
        return new self(BookingCodeStatus::Manual, null, $message, $requestPayload);
    }

    public static function failed(string $message, array $requestPayload = [], array $responsePayload = []): self
    {
        return new self(BookingCodeStatus::Failed, null, $message, $requestPayload, $responsePayload);
    }

    public function isConfirmed(): bool
    {
        return $this->status === BookingCodeStatus::Confirmed && filled($this->code);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'code' => $this->code,
            'message' => $this->message,
            'expires_at' => $this->expiresAt?->toIso8601String(),
        ];
    }
}
