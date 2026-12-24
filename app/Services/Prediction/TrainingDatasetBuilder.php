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
    public function build(bool $includeDemo = true, ?string $since = null, string $sport = 'football'): array
    {
        $matches = [];
        $isDemo = false;
        $sport = strtolower(trim($sport)) ?: 'football';

        League::query()
            ->where('sport', $sport)
            ->orderBy('id')
            ->each(function (League $league) use (&$matches, &$isDemo, $includeDemo, $since, $sport): void {
                $fixtures = Fixture::query()
                    ->where('league_id', $league->id)
                    ->where('sport', $sport)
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

                    $stats = [];
                    $freeThrows = data_get($fixture->external_payload, 'basketball_stats.free_throws_made');

                    if (is_array($freeThrows) && is_numeric($freeThrows['total'] ?? null)) {
                        $stats['total_free_throws'] = (float) $freeThrows['total'];
                    }

                    $tableTennis = data_get($fixture->external_payload, 'table_tennis_stats');

                    if (is_array($tableTennis) && is_numeric($tableTennis['total_points'] ?? null)) {
                        $stats['total_points'] = (float) $tableTennis['total_points'];

                        if (is_numeric($tableTennis['point_margin'] ?? null)) {
                            $stats['point_margin'] = (float) $tableTennis['point_margin'];
                        }

                        if (is_numeric($tableTennis['home_points'] ?? null)) {
                            $stats['home_points'] = (float) $tableTennis['home_points'];
                        }

                        if (is_numeric($tableTennis['away_points'] ?? null)) {
                            $stats['away_points'] = (float) $tableTennis['away_points'];
                        }

                        $homeSetPoints = $tableTennis['home_set_points'] ?? null;
                        $awaySetPoints = $tableTennis['away_set_points'] ?? null;

                        if (is_array($homeSetPoints) && is_array($awaySetPoints)
                            && is_numeric($homeSetPoints[0] ?? null) && is_numeric($awaySetPoints[0] ?? null)) {
                            $stats['first_game_total_points'] = (float) $homeSetPoints[0] + (float) $awaySetPoints[0];
                        }
                    }

                    $match = [
                        'fixture_id' => $fixture->id,
                        'kickoff_at' => Carbon::parse($fixture->kickoff_at)->toIso8601String(),
                        'features' => $featurePayload,
                        'home_goals' => (int) $fixture->home_score,
                        'away_goals' => (int) $fixture->away_score,
                        'ht_home_goals' => $fixture->ht_home_score !== null ? (int) $fixture->ht_home_score : null,
                        'ht_away_goals' => $fixture->ht_away_score !== null ? (int) $fixture->ht_away_score : null,
                    ];

                    if ($stats !== []) {
                        $match['stats'] = $stats;
                    }

                    $matches[] = $match;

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
