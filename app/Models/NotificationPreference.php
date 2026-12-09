<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'email_predictions',
    'email_results',
    'email_digest',
    'push_predictions',
    'push_results',
    'responsible_play_reminders',
    'digest_hour',
])]
class NotificationPreference extends Model
{
    protected function casts(): array
    {
        return [
            'email_predictions' => 'boolean',
            'email_results' => 'boolean',
            'email_digest' => 'boolean',
            'push_predictions' => 'boolean',
            'push_results' => 'boolean',
            'responsible_play_reminders' => 'boolean',
            'digest_hour' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
