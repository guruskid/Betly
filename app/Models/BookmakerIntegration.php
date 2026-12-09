<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'slug', 'driver', 'logo_url', 'website_url', 'betting_url', 'api_base_url',
    'api_key', 'api_secret', 'is_enabled', 'supports_direct_booking', 'configuration',
    'last_tested_at', 'last_test_status',
])]
class BookmakerIntegration extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
            'is_enabled' => 'boolean',
            'supports_direct_booking' => 'boolean',
            'configuration' => 'array',
            'last_tested_at' => 'datetime',
        ];
    }

    public function slips(): HasMany
    {
        return $this->hasMany(BettingSlip::class);
    }

    public function bookingCodes(): HasMany
    {
        return $this->hasMany(BookmakerBookingCode::class);
    }

    public function hasApiCredentials(): bool
    {
        return filled($this->api_base_url) && filled($this->api_key);
    }

    public function supportsAuthorisedBooking(): bool
    {
        return $this->is_enabled && $this->supports_direct_booking && $this->hasApiCredentials();
    }
}
