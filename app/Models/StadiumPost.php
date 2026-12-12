<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'fixture_id', 'user_id', 'parent_id', 'prediction_market_id',
    'kind', 'emoji', 'body', 'likes_count', 'is_hidden',
])]
class StadiumPost extends Model
{
    public const KIND_DISCUSSION = 'discussion';

    public const KIND_REACTION = 'reaction';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'likes_count' => 'integer',
            'is_hidden' => 'boolean',
        ];
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(PredictionMarket::class, 'prediction_market_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('created_at');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(StadiumPostLike::class);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_hidden', false);
    }

    public function scopeDiscussions(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_DISCUSSION);
    }

    public function scopeReactions(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_REACTION);
    }
}
