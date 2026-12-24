<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'model_id', 'sport', 'market', 'live_metrics', 'calibration_metrics',
    'feature_drift', 'degradation', 'payload', 'captured_at',
])]
class MlMonitoringSnapshot extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'live_metrics' => 'array',
            'calibration_metrics' => 'array',
            'feature_drift' => 'array',
            'degradation' => 'array',
            'payload' => 'array',
            'captured_at' => 'datetime',
        ];
    }
}
