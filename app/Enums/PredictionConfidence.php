<?php

namespace App\Enums;

enum PredictionConfidence: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::High => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30',
            self::Medium => 'bg-amber-500/15 text-amber-300 ring-amber-400/30',
            self::Low => 'bg-slate-500/15 text-slate-300 ring-slate-400/20',
        };
    }

    public function barClasses(): string
    {
        return match ($this) {
            self::High => 'bg-emerald-400',
            self::Medium => 'bg-amber-400',
            self::Low => 'bg-slate-400',
        };
    }

    public static function fromScore(float $relativeScore): self
    {
        return match (true) {
            $relativeScore >= 70 => self::High,
            $relativeScore >= 45 => self::Medium,
            default => self::Low,
        };
    }
}
