<?php

namespace App\Enums;

enum FixtureStatus: string
{
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Halftime = 'halftime';
    case Finished = 'finished';
    case Postponed = 'postponed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Live => 'Live',
            self::Halftime => 'Half-time',
            self::Finished => 'Full-time',
            self::Postponed => 'Postponed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Scheduled => 'bg-slate-500/15 text-slate-300 ring-slate-400/20',
            self::Live, self::Halftime => 'bg-rose-500/15 text-rose-300 ring-rose-400/30',
            self::Finished => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/20',
            self::Postponed, self::Cancelled => 'bg-amber-500/15 text-amber-300 ring-amber-400/20',
        };
    }

    public function isFinished(): bool
    {
        return $this === self::Finished;
    }

    public function isLive(): bool
    {
        return in_array($this, [self::Live, self::Halftime], true);
    }

    public function isOpenForPredictions(): bool
    {
        return $this === self::Scheduled;
    }
}
