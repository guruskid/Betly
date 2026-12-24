<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'deployment_id', 'action', 'sport', 'market', 'model_id', 'previous_model_id',
    'actor', 'reason', 'validation_metrics', 'decided_at',
])]
class MlDeployment extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'validation_metrics' => 'array',
            'decided_at' => 'datetime',
        ];
    }
}
