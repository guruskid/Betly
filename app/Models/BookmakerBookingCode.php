<?php

namespace App\Models;

use App\Enums\BookingCodeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'betting_slip_id', 'bookmaker_integration_id', 'code', 'status',
    'request_payload', 'response_payload', 'generated_at', 'expires_at',
])]
class BookmakerBookingCode extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BookingCodeStatus::class,
            'request_payload' => 'array',
            'response_payload' => 'array',
            'generated_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(BettingSlip::class, 'betting_slip_id');
    }

    public function bookmaker(): BelongsTo
    {
        return $this->belongsTo(BookmakerIntegration::class, 'bookmaker_integration_id');
    }
}
