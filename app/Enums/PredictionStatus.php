<?php

namespace App\Enums;

enum PredictionStatus: string
{
    case Pending = 'pending';
    case Won = 'won';
    case Lost = 'lost';
    case Void = 'void';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-sky-500/15 text-sky-300 ring-sky-400/25',
            self::Won => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30',
            self::Lost => 'bg-rose-500/15 text-rose-300 ring-rose-400/30',
            self::Void => 'bg-slate-500/15 text-slate-300 ring-slate-400/20',
        };
    }

    public function isSettled(): bool
    {
        return $this !== self::Pending;
    }
}
