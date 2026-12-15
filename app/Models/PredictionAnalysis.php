<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'fixture_id', 'status', 'source', 'model_name', 'model_version', 'input_hash',
    'data_quality', 'recommended_review', 'summary', 'payload', 'duration_ms',
    'error', 'requested_at', 'completed_at',
])]
class PredictionAnalysis extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_DISABLED = 'disabled';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recommended_review' => 'boolean',
            'payload' => 'array',
            'duration_ms' => 'integer',
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED)->whereNotNull('payload');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED && is_array($this->payload);
    }

    /**
     * Shape returned to the mobile API and admin views.
     *
     * @return array<string, mixed>
     */
    public function toApiPayload(): array
    {
        return [
            'fixture_id' => $this->fixture_id,
            'status' => $this->status,
            'source' => $this->source,
            'model' => $this->model_name,
            'model_version' => $this->model_version,
            'data_quality' => $this->data_quality,
            'recommended_review' => $this->recommended_review,
            'summary' => $this->summary,
            'analysis' => $this->payload['analysis'] ?? null,
            'evidence' => $this->payload['evidence'] ?? null,
            'llm' => $this->payload['llm'] ?? null,
            'duration_ms' => $this->duration_ms,
            'generated_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
