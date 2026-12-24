<?php

namespace Database\Factories;

use App\Models\MlTrainingJob;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MlTrainingJob>
 */
class MlTrainingJobFactory extends Factory
{
    protected $model = MlTrainingJob::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_type' => 'candidates',
            'sport' => 'football',
            'market' => 'match_result',
            'algorithms' => ['xgboost', 'logistic_regression'],
            'status' => MlTrainingJob::STATUS_QUEUED,
        ];
    }
}
