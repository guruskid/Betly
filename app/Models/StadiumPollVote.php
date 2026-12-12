<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stadium_poll_id', 'stadium_poll_option_id', 'user_id'])]
class StadiumPollVote extends Model
{
    public function poll(): BelongsTo
    {
        return $this->belongsTo(StadiumPoll::class, 'stadium_poll_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(StadiumPollOption::class, 'stadium_poll_option_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
