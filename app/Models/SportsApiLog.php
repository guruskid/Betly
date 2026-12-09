<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'provider', 'endpoint', 'method', 'status_code', 'success', 'duration_ms',
    'request_payload', 'response_excerpt', 'error',
])]
class SportsApiLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'success' => 'boolean',
            'request_payload' => 'array',
        ];
    }
}
