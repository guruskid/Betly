<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Models\League;
use Illuminate\Support\Carbon;

class TrainingDatasetBuilder
{
    public function __construct(private readonly FixtureFeatureBuilder $features) {}

    /**
     * Build a leakage-safe historical dataset using only results available
     * before each kick-off. Progressive league positions are computed on the
     * fly rather than reading the current table.
     *
     * @return array{matches: array<int, array<string, mixed>>, demo: bool}
     */
    public function build(bool $includeDemo = true, ?string $since = null): array
    {
        $matches = [];
        $isDemo = false;

        League::query()->orderBy('id')->each(function (League $league) use (&$matches, &$isDemo, $includeDemo, $since): void {
            $fixtures = Fixture::query()
                ->where('league_id', $league->id)
                ->where('status', 'finished')
                ->whereNotNull('home_score')
                ->whereNotNull('away_score')
                ->when($since !== null, fn ($query) => $query->where('kickoff_at', '>=', Carbon::parse($since)))
                ->with(['league', 'homeTeam', 'awayTeam'])
                ->orderBy('kickoff_at')
                ->orderBy('id')
                ->get();

            $tables = [];

            foreach ($fixtures as $fixture) {
                if (! $includeDemo && (($fixture->external_payload['demo'] ?? false) === true)) {
                    continue;
                }

                $season = (int) ($fixture->season ?? 0);
                $tables[$season] ??= [];
                $homePosition = $this->positionFor($tables[$season], $fixture->home_team_id);
                $awayPosition = $this->positionFor($tables[$season], $fixture->away_team_id);

                try {
                    $featurePayload = $this->features->build($fixture, $homePosition, $awayPosition, false);
                } catch (\Throwable $exception) {
                    report($exception);

                    continue;
                }

                if (($fixture->external_payload['demo'] ?? false) === true) {
                    $isDemo = true;
                }

                $matches[] = [
                    'fixture_id' => $fixture->id,
                    'kickoff_at' => Carbon::parse($fixture->kickoff_at)->toIso8601String(),
                    'features' => $featurePayload,
                    'home_goals' => (int) $fixture->home_score,
                    'away_goals' => (int) $fixture->away_score,
                    'ht_home_goals' => $fixture->ht_home_score !== null ? (int) $fixture->ht_home_score : null,
                    'ht_away_goals' => $fixture->ht_away_score !== null ? (int) $fixture->ht_away_score : null,
                ];

                $this->updateTable($tables[$season], $fixture);
            }
        });

        return ['matches' => $matches, 'demo' => $isDemo];
    }

    /**
     * @param  array<int, array{points: int, goal_difference: int, goals_for: int}>  $table
     */
    private function positionFor(array $table, int $teamId): ?int
    {
        if (! isset($table[$teamId])) {
            return null;
        }

        $ordered = collect($table)->sortBy([
            fn (array $row) => -$row['points'],
            fn (array $row) => -$row['goal_difference'],
            fn (array $row) => -$row['goals_for'],
        ])->keys()->values();

        $index = $ordered->search($teamId);

        return $index === false ? null : $index + 1;
    }

    /**
     * @param  array<int, array{points: int, goal_difference: int, goals_for: int}>  $table
     */
    private function updateTable(array &$table, Fixture $fixture): void
    {
        $homeGoals = (int) $fixture->home_score;
        $awayGoals = (int) $fixture->away_score;

        foreach ([$fixture->home_team_id, $fixture->away_team_id] as $teamId) {
            $table[$teamId] ??= ['points' => 0, 'goal_difference' => 0, 'goals_for' => 0];
        }

        $table[$fixture->home_team_id]['goals_for'] += $homeGoals;
        $table[$fixture->home_team_id]['goal_difference'] += $homeGoals - $awayGoals;
        $table[$fixture->away_team_id]['goals_for'] += $awayGoals;
        $table[$fixture->away_team_id]['goal_difference'] += $awayGoals - $homeGoals;

        if ($homeGoals > $awayGoals) {
            $table[$fixture->home_team_id]['points'] += 3;
        } elseif ($homeGoals < $awayGoals) {
            $table[$fixture->away_team_id]['points'] += 3;
        } else {
            $table[$fixture->home_team_id]['points']++;
            $table[$fixture->away_team_id]['points']++;
        }
    }
}
