<?php

namespace App\Enums;

enum BettingSlipStatus: string
{
    case Draft = 'draft';
    case Ready = 'ready';
    case Unsupported = 'unsupported';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Ready => 'Ready',
            self::Unsupported => 'Manual transfer',
            self::Pending => 'Awaiting bookmaker',
            self::Confirmed => 'Confirmed',
            self::Failed => 'Failed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Ready => 'bg-[#eaf3ec] text-[#1d7047] ring-[#cfe0d4]',
            self::Confirmed => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30',
            self::Pending => 'bg-amber-500/15 text-amber-300 ring-amber-400/30',
            self::Unsupported => 'bg-sky-500/15 text-sky-300 ring-sky-400/25',
            self::Failed => 'bg-rose-500/15 text-rose-300 ring-rose-400/30',
            self::Draft => 'bg-slate-500/15 text-slate-300 ring-slate-400/20',
        };
    }
}
