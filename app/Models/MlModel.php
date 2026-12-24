<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'model_id', 'algorithm', 'model_type', 'version', 'sport', 'market', 'markets', 'task', 'status',
    'is_champion', 'is_incumbent', 'dataset_version', 'training_date', 'training_duration_ms',
    'features_used', 'hyperparameters', 'validation_metrics', 'calibration_metrics', 'artifact_path',
    'promotion_recommendation', 'member_ids', 'member_weights', 'approved_by', 'promoted_at',
    'metadata', 'last_synced_at',
])]
class MlModel extends Model
{
    use HasFactory;

    public const STATUS_REGISTERED = 'registered';

    public const STATUS_TRAINING = 'training';

    public const STATUS_TRAINED = 'trained';

    public const STATUS_VALIDATING = 'validating';

    public const STATUS_CHALLENGER = 'challenger';

    public const STATUS_CHAMPION = 'champion';

    public const STATUS_PRODUCTION = 'production';

    public const STATUS_DEPRECATED = 'deprecated';

    public const STATUS_FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'markets' => 'array',
            'features_used' => 'array',
            'hyperparameters' => 'array',
            'validation_metrics' => 'array',
            'calibration_metrics' => 'array',
            'promotion_recommendation' => 'array',
            'member_ids' => 'array',
            'member_weights' => 'array',
            'metadata' => 'array',
            'is_champion' => 'boolean',
            'is_incumbent' => 'boolean',
            'training_date' => 'datetime',
            'promoted_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function deployments(): HasMany
    {
        return $this->hasMany(MlDeployment::class, 'model_id', 'model_id');
    }

    public function scopeProduction(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PRODUCTION);
    }

    public function scopeChallenger(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CHALLENGER);
    }

    public function scopeForSport(Builder $query, ?string $sport): Builder
    {
        return $query->when(filled($sport), fn (Builder $inner): Builder => $inner->where('sport', $sport));
    }

    public function scopeForMarket(Builder $query, ?string $market): Builder
    {
        return $query->when(filled($market), fn (Builder $inner): Builder => $inner->where('market', $market));
    }

    public function isProduction(): bool
    {
        return $this->status === self::STATUS_PRODUCTION;
    }

    public function isEnsemble(): bool
    {
        return $this->model_type === 'ensemble';
    }

    public function statusLabel(): string
    {
        return ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function statusBadgeClasses(): string
    {
        return match ($this->status) {
            self::STATUS_PRODUCTION => 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30',
            self::STATUS_CHALLENGER => 'bg-sky-500/15 text-sky-300 ring-sky-400/25',
            self::STATUS_CHAMPION, self::STATUS_TRAINED, self::STATUS_VALIDATING => 'bg-amber-500/15 text-amber-300 ring-amber-400/25',
            self::STATUS_FAILED => 'bg-rose-500/15 text-rose-300 ring-rose-400/25',
            default => 'bg-slate-500/15 text-slate-300 ring-slate-400/20',
        };
    }
}
