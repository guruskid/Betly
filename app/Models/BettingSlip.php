<?php

namespace App\Models;

use App\Enums\BettingSlipStatus;
use App\Enums\BookingCodeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'uuid', 'user_id', 'bookmaker_integration_id', 'status', 'code', 'code_status',
    'code_generated_at', 'expires_at', 'settled_at', 'selections_count', 'total_odds', 'share_token', 'meta',
])]
class BettingSlip extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BettingSlipStatus::class,
            'code_status' => BookingCodeStatus::class,
            'code_generated_at' => 'datetime',
            'expires_at' => 'datetime',
            'settled_at' => 'datetime',
            'total_odds' => 'decimal:3',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookmaker(): BelongsTo
    {
        return $this->belongsTo(BookmakerIntegration::class, 'bookmaker_integration_id');
    }

    public function selections(): HasMany
    {
        return $this->hasMany(BettingSlipSelection::class)->orderBy('sort_order');
    }

    public function bookingCodes(): HasMany
    {
        return $this->hasMany(BookmakerBookingCode::class);
    }

    public function hasConfirmedCode(): bool
    {
        return $this->code_status instanceof BookingCodeStatus
            ? $this->code_status->isConfirmed()
            : $this->code_status === BookingCodeStatus::Confirmed->value;
    }

    public function isWon(): bool
    {
        return $this->status === BettingSlipStatus::Won;
    }

    public function isKept(): bool
    {
        return ! empty($this->meta['kept_at']);
    }

    public function needsCelebration(): bool
    {
        return $this->isWon() && empty($this->meta['celebrated_at']);
    }

    public function markKept(): void
    {
        $this->forceFill([
            'meta' => array_merge($this->meta ?? [], ['kept_at' => now()->toIso8601String()]),
        ])->save();
    }

    public function markCelebrated(): void
    {
        $this->forceFill([
            'meta' => array_merge($this->meta ?? [], ['celebrated_at' => now()->toIso8601String()]),
        ])->save();
    }
}
