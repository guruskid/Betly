<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Models\League;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds league table positions from finished fixtures before kick-off.
 *
 * `league_standings` is only populated when a provider supplies a table.
 * Training always computed positions progressively from results, so using an
 * empty standings table at prediction time silently dropped the position
 * features (and their gap) from every live call. This resolver reproduces
 * TrainingDatasetBuilder's ordering so inference sees the same inputs.
 */
class LeagueTableResolver
{
    /** @var array<string, Collection<int, object>> */
    private array $cache = [];

    /**
     * @return Collection<int, object>
     */
    public function positions(League|int $league, Carbon $before, ?int $season = null): Collection
    {
        $leagueId = $league instanceof League ? $league->id : $league;
        $key = $leagueId.'|'.$before->getTimestamp().'|'.($season ?? 'all');

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $fixtures = Fixture::query()
            ->where('league_id', $leagueId)
            ->where('status', 'finished')
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->when($season !== null, fn ($query) => $query->where('season', $season))
            ->where('kickoff_at', '<', $before)
            ->get(['home_team_id', 'away_team_id', 'home_score', 'away_score']);

        $table = [];

        foreach ($fixtures as $fixture) {
            $homeGoals = (int) $fixture->home_score;
            $awayGoals = (int) $fixture->away_score;
            $homeId = (int) $fixture->home_team_id;
            $awayId = (int) $fixture->away_team_id;

            $table[$homeId] ??= $this->emptyRow();
            $table[$awayId] ??= $this->emptyRow();

            $this->applyResult($table[$homeId], $homeGoals, $awayGoals);
            $this->applyResult($table[$awayId], $awayGoals, $homeGoals);
        }

        uasort($table, fn (array $left, array $right): int => [
            $right['points'],
            $right['goal_difference'],
            $right['goals_for'],
        ] <=> [
            $left['points'],
            $left['goal_difference'],
            $left['goals_for'],
        ]);

        $positions = collect();
        $position = 1;

        foreach ($table as $teamId => $row) {
            $positions->put($teamId, (object) [
                'team_id' => (int) $teamId,
                'position' => $position++,
                'played' => $row['played'],
                'won' => $row['won'],
                'drawn' => $row['drawn'],
                'lost' => $row['lost'],
                'goals_for' => $row['goals_for'],
                'goals_against' => $row['goals_against'],
                'goal_difference' => $row['goal_difference'],
                'points' => $row['points'],
            ]);
        }

        return $this->cache[$key] = $positions;
    }

    public function positionFor(League|int $league, Carbon $before, int $teamId, ?int $season = null): ?int
    {
        $row = $this->positions($league, $before, $season)->get($teamId);

        return $row !== null ? (int) $row->position : null;
    }

    /**
     * @return array{played: int, won: int, drawn: int, lost: int, goals_for: int, goals_against: int, goal_difference: int, points: int}
     */
    private function emptyRow(): array
    {
        return [
            'played' => 0,
            'won' => 0,
            'drawn' => 0,
            'lost' => 0,
            'goals_for' => 0,
            'goals_against' => 0,
            'goal_difference' => 0,
            'points' => 0,
        ];
    }

    /**
     * @param  array{played: int, won: int, drawn: int, lost: int, goals_for: int, goals_against: int, goal_difference: int, points: int}  $row
     */
    private function applyResult(array &$row, int $scored, int $conceded): void
    {
        $row['played']++;
        $row['goals_for'] += $scored;
        $row['goals_against'] += $conceded;
        $row['goal_difference'] += $scored - $conceded;

        if ($scored > $conceded) {
            $row['won']++;
            $row['points'] += 3;
        } elseif ($scored === $conceded) {
            $row['drawn']++;
            $row['points']++;
        } else {
            $row['lost']++;
        }
    }
}
