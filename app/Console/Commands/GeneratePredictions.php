<?php

namespace App\Console\Commands;

use App\Services\Prediction\PredictionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:generate-predictions {--limit=48 : Maximum number of fixtures} {--force : Regenerate predictions that already exist}')]
#[Description('Ask the Python AI engine for predictions and persist every supported market.')]
class GeneratePredictions extends Command
{
    public function handle(PredictionService $predictions): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $force = (bool) $this->option('force');

        $this->info("Generating predictions for up to {$limit} upcoming fixtures...");

        try {
            $result = $predictions->generateForUpcoming($limit, $force);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Fixtures', 'Prediction rows', 'Errors'],
            [[$result['fixtures'], $result['predictions'], count($result['errors'])]],
        );

        if ($result['errors'] !== []) {
            foreach ($result['errors'] as $fixtureId => $error) {
                $this->warn("Fixture {$fixtureId}: {$error}");
            }

            return self::FAILURE;
        }

        $this->info('Predictions stored successfully.');

        return self::SUCCESS;
    }
}
