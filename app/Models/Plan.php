<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'slug', 'description', 'price', 'currency', 'billing_period',
    'features', 'is_active', 'is_default', 'sort_order', 'provider_price_id',
    'gateway_price_ids',
])]
class Plan extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'features' => 'array',
            'gateway_price_ids' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    public function maxBuilderSelections(): int
    {
        return (int) ($this->features['max_builder_selections'] ?? 3);
    }

    public function isFree(): bool
    {
        return (float) $this->price <= 0;
    }

    public function gatewayPriceId(string $gateway): ?string
    {
        $ids = $this->gateway_price_ids ?? [];
        $value = $ids[$gateway] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function setGatewayPriceId(string $gateway, ?string $priceId): void
    {
        $ids = $this->gateway_price_ids ?? [];
        $ids[$gateway] = $priceId;
        $this->gateway_price_ids = $ids;
    }
}
