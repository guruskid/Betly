<?php

namespace App\Enums;

enum BookingCodeStatus: string
{
    case Unavailable = 'unavailable';
    case Manual = 'manual';
    case UserProvided = 'user_provided';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Unavailable => 'Not available',
            self::Manual => 'Code unavailable',
            self::UserProvided => 'Saved by you',
            self::Pending => 'Pending confirmation',
            self::Confirmed => 'Confirmed by bookmaker',
            self::Failed => 'Generation failed',
        };
    }

    public function isConfirmed(): bool
    {
        return $this === self::Confirmed;
    }
}
