<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'comparison_id', 'sport', 'market', 'task', 'dataset_version', 'samples', 'folds',
    'ranking', 'best_algorithm', 'best_metrics', 'results', 'generated_at',
])]
class MlModelComparison extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ranking' => 'array',
            'best_metrics' => 'array',
            'results' => 'array',
            'generated_at' => 'datetime',
        ];
    }
}
