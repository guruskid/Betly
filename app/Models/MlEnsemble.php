<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'model_id', 'name', 'sport', 'market', 'method', 'status', 'member_ids', 'member_weights',
    'validation_metrics', 'calibration_metrics', 'promotion_recommendation', 'artifact_path', 'metadata',
])]
class MlEnsemble extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'member_ids' => 'array',
            'member_weights' => 'array',
            'validation_metrics' => 'array',
            'calibration_metrics' => 'array',
            'promotion_recommendation' => 'array',
            'metadata' => 'array',
        ];
    }
}
