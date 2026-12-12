<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stadium_post_id', 'user_id'])]
class StadiumPostLike extends Model
{
    public function post(): BelongsTo
    {
        return $this->belongsTo(StadiumPost::class, 'stadium_post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
