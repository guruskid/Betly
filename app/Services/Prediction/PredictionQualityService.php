<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Models\TeamForm;
use Illuminate\Support\Collection;

class PredictionQualityService
{
    private const RECENT_FORM_TARGET_PER_TEAM = 5;

    /**
     * @return array<string, mixed>
     */
    public function forFixture(Fixture $fixture): array
    {
        $fixture->loadMissing(['statistics', 'recommendedPredictions.market']);

        $form = TeamForm::query()
            ->whereIn('team_id', [$fixture->home_team_id, $fixture->away_team_id])
            ->latest('played_at')
            ->get()
            ->groupBy('team_id')
            ->map(fn (Collection $entries) => $entries->take(self::RECENT_FORM_TARGET_PER_TEAM));

        return $this->buildQuality($fixture, $form);
    }

    /**
     * @param  Collection<int, Fixture>  $fixtures
     * @return Collection<int, array<string, mixed>>
     */
    public function forFixtures(Collection $fixtures): Collection
    {
        if ($fixtures->isEmpty()) {
            return collect();
        }

        $fixtures->loadMissing(['statistics', 'recommendedPredictions.market']);
        $teamIds = $fixtures
            ->flatMap(fn (Fixture $fixture): array => [$fixture->home_team_id, $fixture->away_team_id])
            ->unique()
            ->values();

        $form = TeamForm::query()
            ->whereIn('team_id', $teamIds)
            ->latest('played_at')
            ->get()
            ->groupBy('team_id')
            ->map(fn (Collection $entries) => $entries->take(self::RECENT_FORM_TARGET_PER_TEAM));

        return $fixtures->mapWithKeys(fn (Fixture $fixture): array => [
            $fixture->id => $this->buildQuality($fixture, $form),
        ]);
    }

    /**
     * @param  Collection<int, Collection<int, TeamForm>>  $formByTeam
     * @return array<string, mixed>
     */
    private function buildQuality(Fixture $fixture, Collection $formByTeam): array
    {
        $homeSamples = $formByTeam->get($fixture->home_team_id, collect())->count();
        $awaySamples = $formByTeam->get($fixture->away_team_id, collect())->count();
        $sampleCount = $homeSamples + $awaySamples;
        $sampleTarget = self::RECENT_FORM_TARGET_PER_TEAM * 2;
        $coverage = round(min(1, $sampleCount / $sampleTarget) * 100, 1);

        $statistics = $fixture->statistics;
        $statisticsTeams = $statistics->pluck('team_id')->unique()->count();
        $xgTeams = $statistics->filter(fn ($statistic): bool => $statistic->xg !== null)->count();
        $predictions = $fixture->recommendedPredictions;
        $oddsCount = $predictions->filter(fn ($prediction): bool => $prediction->odds !== null)->count();
        $experimentalCount = $predictions->filter(fn ($prediction): bool => $prediction->is_experimental)->count();
        $bestPrediction = $fixture->bestPrediction();

        $factors = collect([
            "{$homeSamples}/5 recent home-team form entries and {$awaySamples}/5 away-team entries are available.",
        ]);

        if ($statisticsTeams > 0) {
            $factors->push("Match statistics cover {$statisticsTeams} of 2 teams.");
        }

        if ($xgTeams > 0) {
            $factors->push("xG is available for {$xgTeams} of 2 teams.");
        }

        if ($oddsCount > 0) {
            $factors->push("Bookmaker odds are available for {$oddsCount} recommended outcome"
                .($oddsCount === 1 ? '' : 's').'.');
        }

        if ($bestPrediction?->explanation) {
            $factors->push('Model note: '.str($bestPrediction->explanation)->limit(150)->toString());
        }

        $summary = match (true) {
            $predictions->isEmpty() => 'No published model predictions yet.',
            $coverage >= 80 && $statisticsTeams === 2 && $xgTeams === 2 => 'Broad recent-form and xG coverage supports this analysis.',
            $coverage >= 80 => 'Recent-form coverage is strong; some supporting match data is unavailable.',
            $coverage >= 40 => 'Some recent data is available, with limited supporting coverage.',
            default => 'Limited recent data is available, so interpret the prediction cautiously.',
        };

        return [
            'sample_size' => [
                'home' => $homeSamples,
                'away' => $awaySamples,
                'total' => $sampleCount,
                'target' => $sampleTarget,
                'coverage_percent' => $coverage,
                'label' => match (true) {
                    $coverage >= 80 => 'Strong',
                    $coverage >= 40 => 'Developing',
                    default => 'Limited',
                },
            ],
            'availability' => [
                'statistics' => $statisticsTeams > 0,
                'statistics_teams' => $statisticsTeams,
                'xg' => $xgTeams > 0,
                'xg_teams' => $xgTeams,
                'odds' => $oddsCount > 0,
                'odds_outcomes' => $oddsCount,
            ],
            'experimental' => $experimentalCount > 0,
            'fully_experimental' => $predictions->isNotEmpty() && $experimentalCount === $predictions->count(),
            'experimental_predictions' => $experimentalCount,
            'published_predictions' => $predictions->count(),
            'summary' => $summary,
            'factors' => $factors->take(5)->values()->all(),
        ];
    }
}
