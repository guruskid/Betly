<?php

namespace App\Models;

use App\Services\Billing\PlanAccessService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'title', 'message', 'level', 'audience', 'action_label', 'action_url',
    'starts_at', 'ends_at', 'is_active', 'created_by',
])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $inner) => $inner->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $inner) => $inner->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public function scopeForUser(Builder $query, ?User $user): Builder
    {
        $premium = app(PlanAccessService::class)->hasPremium($user);

        return $query->where(function (Builder $inner) use ($premium): void {
            $inner->where('audience', 'all');

            if ($premium) {
                $inner->orWhere('audience', 'pro');
            } else {
                $inner->orWhere('audience', 'free');
            }
        });
    }
}
