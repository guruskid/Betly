<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Models\League;
use App\Models\LeagueStanding;
use App\Models\SystemSetting;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FixtureFeatureBuilder
{
    private const RECENT_MATCHES = 10;

    /**
     * Build the feature contract consumed by the Python engine.
     *
     * @return array<string, mixed>
     */
    public function build(
        Fixture $fixture,
        ?int $homePosition = null,
        ?int $awayPosition = null,
        bool $useCurrentStandings = true,
    ): array {
        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam']);

        $kickoff = Carbon::parse($fixture->kickoff_at);
        $home = $this->teamFeatures($fixture->homeTeam, $kickoff, $fixture->league, $homePosition, $useCurrentStandings, $fixture);
        $away = $this->teamFeatures($fixture->awayTeam, $kickoff, $fixture->league, $awayPosition, $useCurrentStandings, $fixture);

        return [
            'fixture' => [
                'fixture_id' => $fixture->id,
                'home_team' => $fixture->homeTeam->name,
                'away_team' => $fixture->awayTeam->name,
                'league' => $fixture->league->name,
                'kickoff_at' => $kickoff->toIso8601String(),
                'data_source' => $this->dataSource($fixture),
            ],
            'home' => $home,
            'away' => $away,
            'h2h' => $this->headToHead($fixture, $kickoff),
            'league' => $this->leagueContext($fixture->league, $kickoff),
            'market' => $this->marketFeatures($fixture),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function teamFeatures(
        Team $team,
        Carbon $before,
        League $league,
        ?int $position = null,
        bool $useCurrentStandings = true,
        ?Fixture $fixture = null,
    ): array {
        $teamIds = $fixture !== null ? $fixture->teamIdentityIds($team) : collect([$team->id]);
        $matches = $this->recentFixtures($teamIds, $before);

        $wins = $draws = $losses = $goalsFor = $goalsAgainst = 0;
        $homeMatches = $homeGoalsFor = $homeGoalsAgainst = 0;
        $awayMatches = $awayGoalsFor = $awayGoalsAgainst = 0;
        $homeWins = $homeDraws = $homeLosses = 0;
        $awayWins = $awayDraws = $awayLosses = 0;
        $cleanSheets = $failedToScore = $over25 = $btts = 0;
        $xGForSum = $xGForCount = 0;
        $xGAgainstSum = $xGAgainstCount = 0;
        $corners = [];
        $cornersAgainst = [];
        $cards = [];
        $cardsAgainst = [];
        $possession = [];
        $recentWeight = 0.0;
        $recentPoints = 0.0;
        $recentGoalsFor = 0.0;
        $recentGoalsAgainst = 0.0;
        $lastPlayed = null;

        foreach ($matches->values() as $index => $match) {
            $isHome = $teamIds->contains($match->home_team_id);
            $teamGoals = $isHome ? (int) $match->home_score : (int) $match->away_score;
            $opponentGoals = $isHome ? (int) $match->away_score : (int) $match->home_score;

            $goalsFor += $teamGoals;
            $goalsAgainst += $opponentGoals;
            $weight = 0.82 ** $index;
            $recentWeight += $weight;
            $recentGoalsFor += $teamGoals * $weight;
            $recentGoalsAgainst += $opponentGoals * $weight;
            $recentPoints += ($teamGoals > $opponentGoals ? 3 : ($teamGoals === $opponentGoals ? 1 : 0)) * $weight;

            if ($teamGoals > $opponentGoals) {
                $wins++;
            } elseif ($teamGoals === $opponentGoals) {
                $draws++;
            } else {
                $losses++;
            }

            if ($isHome) {
                $homeMatches++;
                $homeGoalsFor += $teamGoals;
                $homeGoalsAgainst += $opponentGoals;
                if ($teamGoals > $opponentGoals) {
                    $homeWins++;
                } elseif ($teamGoals === $opponentGoals) {
                    $homeDraws++;
                } else {
                    $homeLosses++;
                }
            } else {
                $awayMatches++;
                $awayGoalsFor += $teamGoals;
                $awayGoalsAgainst += $opponentGoals;
                if ($teamGoals > $opponentGoals) {
                    $awayWins++;
                } elseif ($teamGoals === $opponentGoals) {
                    $awayDraws++;
                } else {
                    $awayLosses++;
                }
            }

            $cleanSheets += $opponentGoals === 0 ? 1 : 0;
            $failedToScore += $teamGoals === 0 ? 1 : 0;
            $over25 += ($teamGoals + $opponentGoals) >= 3 ? 1 : 0;
            $btts += ($teamGoals > 0 && $opponentGoals > 0) ? 1 : 0;

            $statistics = $match->statistics->firstWhere('team_id', $team->id);
            if ($statistics) {
                if ($statistics->xg !== null) {
                    $xGForSum += (float) $statistics->xg;
                    $xGForCount++;
                }
                if ($statistics->corners !== null) {
                    $corners[] = (float) $statistics->corners;
                }
                $yellow = (int) ($statistics->yellow_cards ?? 0);
                $red = (int) ($statistics->red_cards ?? 0);
                $cards[] = (float) ($yellow + $red);
                if ($statistics->possession !== null) {
                    $possession[] = (float) $statistics->possession;
                }
            }

            $lastPlayed ??= Carbon::parse($match->kickoff_at);

            $opponentId = $isHome ? $match->away_team_id : $match->home_team_id;
            $opponentStatistics = $match->statistics->firstWhere('team_id', $opponentId);

            if ($opponentStatistics && $opponentStatistics->xg !== null) {
                $xGAgainstSum += (float) $opponentStatistics->xg;
                $xGAgainstCount++;
            }
            if ($opponentStatistics?->corners !== null) {
                $cornersAgainst[] = (float) $opponentStatistics->corners;
            }
            if ($opponentStatistics) {
                $cardsAgainst[] = (float) (
                    (int) ($opponentStatistics->yellow_cards ?? 0)
                    + (int) ($opponentStatistics->red_cards ?? 0)
                );
            }
        }

        if ($position === null && $useCurrentStandings) {
            $position = LeagueStanding::query()
                ->where('league_id', $league->id)
                ->where('team_id', $team->id)
                ->where('season', (int) config('football.season', 2026))
                ->value('position');
        }

        $matchCount = $matches->count();

        return [
            'matches' => $matchCount,
            'wins' => $wins,
            'draws' => $draws,
            'losses' => $losses,
            'goals_for' => $goalsFor,
            'goals_against' => $goalsAgainst,
            'goal_difference' => $goalsFor - $goalsAgainst,
            'clean_sheets' => $cleanSheets,
            'failed_to_score' => $failedToScore,
            'over_2_5' => $over25,
            'btts' => $btts,
            'home_matches' => $homeMatches,
            'home_goals_for' => $homeGoalsFor,
            'home_goals_against' => $homeGoalsAgainst,
            'away_matches' => $awayMatches,
            'away_goals_for' => $awayGoalsFor,
            'away_goals_against' => $awayGoalsAgainst,
            'home_wins' => $homeWins,
            'home_draws' => $homeDraws,
            'home_losses' => $homeLosses,
            'away_wins' => $awayWins,
            'away_draws' => $awayDraws,
            'away_losses' => $awayLosses,
            // Per-match xG over the matches that actually carry xG data. Sending a
            // raw total made the engine divide by every match, which deflated the
            // attack rating of any team whose xG coverage is partial. Even as an
            // average, a handful of xG matches is too thin to outrank real goals,
            // so xG is only passed on when it covers most of the sample.
            'xg_for' => $this->covered($xGForCount, $matchCount) ? round($xGForSum / $xGForCount, 3) : null,
            'xg_against' => $this->covered($xGAgainstCount, $matchCount) ? round($xGAgainstSum / $xGAgainstCount, 3) : null,
            'shots' => null,
            'shots_on_target' => null,
            'corners_for' => $corners !== [] ? round(array_sum($corners) / count($corners), 2) : null,
            'corners_against' => $cornersAgainst !== [] ? round(array_sum($cornersAgainst) / count($cornersAgainst), 2) : null,
            'cards_for' => $cards !== [] ? round(array_sum($cards) / count($cards), 2) : null,
            'cards_against' => $cardsAgainst !== [] ? round(array_sum($cardsAgainst) / count($cardsAgainst), 2) : null,
            'possession' => $possession !== [] ? round(array_sum($possession) / count($possession), 1) : null,
            'rest_days' => $lastPlayed ? max(0, (int) $lastPlayed->diffInDays($before)) : null,
            'injuries' => $this->injuryCount($team, $before),
            'standing_position' => $position !== null ? (int) $position : null,
            'points_per_game' => $matchCount > 0 ? round((($wins * 3) + $draws) / $matchCount, 2) : null,
            'recent_points_per_game' => $recentWeight > 0 ? round($recentPoints / $recentWeight, 3) : null,
            'recent_goals_for' => $recentWeight > 0 ? round($recentGoalsFor / $recentWeight, 3) : null,
            'recent_goals_against' => $recentWeight > 0 ? round($recentGoalsAgainst / $recentWeight, 3) : null,
            'home_points_per_game' => $homeMatches > 0 ? round((($homeWins * 3) + $homeDraws) / $homeMatches, 2) : null,
            'away_points_per_game' => $awayMatches > 0 ? round((($awayWins * 3) + $awayDraws) / $awayMatches, 2) : null,
            'home_win_rate' => $homeMatches > 0 ? round($homeWins / $homeMatches, 3) : null,
            'away_win_rate' => $awayMatches > 0 ? round($awayWins / $awayMatches, 3) : null,
            ...($fixture ? $this->lineupFeatures($fixture, $team, $before) : [
                'lineup_available' => false,
                'starters' => 0,
                'previous_starter_continuity' => null,
                'previous_starter_changes' => null,
                'key_starter_continuity' => null,
            ]),
        ];
    }

    /**
     * Confirmed lineups are published before kick-off, so they are safe to use
     * without leaking the result. Continuity compares the current XI against
     * the team's previous XI; the key-player figure focuses on the players who
     * played the most minutes in that previous match.
     *
     * @return array<string, bool|int|float|null>
     */
    private function lineupFeatures(Fixture $fixture, Team $team, Carbon $before): array
    {
        $current = FixtureLineup::query()
            ->where('fixture_id', $fixture->id)
            ->where('team_id', $team->id)
            ->get();

        if ($current->isEmpty()) {
            return [
                'lineup_available' => false,
                'starters' => 0,
                'previous_starter_continuity' => null,
                'previous_starter_changes' => null,
                'key_starter_continuity' => null,
            ];
        }

        $starters = $current->where('is_starter', true)->values();
        $startKeys = $starters->pluck('player_key')->filter()->all();

        $previousFixtureId = Fixture::query()
            ->where('kickoff_at', '<', $before)
            ->where(function ($query) use ($team): void {
                $query->where('home_team_id', $team->id)
                    ->orWhere('away_team_id', $team->id);
            })
            ->whereHas('lineups', fn ($query) => $query
                ->where('team_id', $team->id)
                ->where('is_starter', true))
            ->latest('kickoff_at')
            ->value('id');

        $continuity = null;
        $changes = null;
        $keyContinuity = null;

        if ($previousFixtureId !== null) {
            $previousStarters = FixtureLineup::query()
                ->where('fixture_id', $previousFixtureId)
                ->where('team_id', $team->id)
                ->where('is_starter', true)
                ->get();

            $previousKeys = $previousStarters->pluck('player_key')->filter()->unique()->values();
            $retained = $previousKeys->filter(fn (string $key): bool => in_array($key, $startKeys, true));

            if ($previousKeys->isNotEmpty()) {
                $continuity = round($retained->count() / $previousKeys->count(), 3);
                $changes = $previousKeys->count() - $retained->count();
            }

            $keyPlayers = $previousStarters
                ->sortByDesc(fn (FixtureLineup $player): int => (int) ($player->mins_played ?? 0))
                ->take(5)
                ->pluck('player_key')
                ->unique()
                ->values();

            if ($keyPlayers->isNotEmpty()) {
                $keyRetained = $keyPlayers->filter(fn (string $key): bool => in_array($key, $startKeys, true));
                $keyContinuity = round($keyRetained->count() / $keyPlayers->count(), 3);
            }
        }

        return [
            'lineup_available' => true,
            'starters' => $starters->count(),
            'previous_starter_continuity' => $continuity,
            'previous_starter_changes' => $changes,
            'key_starter_continuity' => $keyContinuity,
        ];
    }

    /**
     * @return Collection<int, Fixture>
     */
    /**
     * @param  Collection<int, int>  $teamIds
     * @return Collection<int, Fixture>
     */
    private function recentFixtures(Collection $teamIds, Carbon $before): Collection
    {
        return Fixture::query()
            ->where('status', 'finished')
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '<', $before)
            ->where(function ($query) use ($teamIds): void {
                $query->whereIn('home_team_id', $teamIds)
                    ->orWhereIn('away_team_id', $teamIds);
            })
            // Load both teams' rows: the opponent's row carries the xG faced.
            ->with('statistics')
            ->latest('kickoff_at')
            ->limit(self::RECENT_MATCHES)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function headToHead(Fixture $fixture, Carbon $before): array
    {
        $homeIds = $fixture->teamIdentityIds($fixture->homeTeam);
        $awayIds = $fixture->teamIdentityIds($fixture->awayTeam);

        $matches = Fixture::query()
            ->where('status', 'finished')
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '<', $before)
            ->where(function ($query) use ($homeIds, $awayIds): void {
                $query->where(function ($inner) use ($homeIds, $awayIds): void {
                    $inner->whereIn('home_team_id', $homeIds)
                        ->whereIn('away_team_id', $awayIds);
                })->orWhere(function ($inner) use ($homeIds, $awayIds): void {
                    $inner->whereIn('home_team_id', $awayIds)
                        ->whereIn('away_team_id', $homeIds);
                });
            })
            ->latest('kickoff_at')
            ->limit(10)
            ->get();

        $homeWins = $draws = $awayWins = 0;
        $totalGoals = 0;
        $homeGoals = 0;
        $awayGoals = 0;

        foreach ($matches as $match) {
            $totalGoals += (int) $match->home_score + (int) $match->away_score;

            $homeIsCurrentHome = $homeIds->contains($match->home_team_id);
            $homeTeamWon = $homeIsCurrentHome
                ? $match->home_score > $match->away_score
                : $match->away_score > $match->home_score;
            $isDraw = $match->home_score === $match->away_score;

            if ($isDraw) {
                $draws++;
            } elseif ($homeTeamWon) {
                $homeWins++;
            } else {
                $awayWins++;
            }

            $homeGoals += $homeIsCurrentHome
                ? (int) $match->home_score
                : (int) $match->away_score;
            $awayGoals += $homeIsCurrentHome
                ? (int) $match->away_score
                : (int) $match->home_score;
        }

        $count = $matches->count();

        return [
            'matches' => $count,
            'home_wins' => $homeWins,
            'draws' => $draws,
            'away_wins' => $awayWins,
            'avg_total_goals' => $count > 0 ? round($totalGoals / $count, 2) : null,
            'avg_home_goals' => $count > 0 ? round($homeGoals / $count, 2) : null,
            'avg_away_goals' => $count > 0 ? round($awayGoals / $count, 2) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Closing-market implied probabilities, when the imported fixture carries
     * odds. Live provider rows without odds send a neutral, flagged fallback.
     *
     * @return array<string, float|bool|null>
     */
    private function marketFeatures(Fixture $fixture): array
    {
        $odds = $fixture->external_payload['consensus_odds']
            ?? $fixture->external_payload['odds']
            ?? null;

        if (! is_array($odds)) {
            return [
                'available' => false,
                'home_probability' => null,
                'draw_probability' => null,
                'away_probability' => null,
                'over_2_5_probability' => null,
                'overround' => null,
            ];
        }

        $home = $this->numericOdd($odds['home'] ?? null);
        $draw = $this->numericOdd($odds['draw'] ?? null);
        $away = $this->numericOdd($odds['away'] ?? null);
        $over = $this->numericOdd($odds['over_2_5'] ?? null);

        if ($home === null || $draw === null || $away === null) {
            return [
                'available' => false,
                'home_probability' => null,
                'draw_probability' => null,
                'away_probability' => null,
                'over_2_5_probability' => null,
                'overround' => null,
            ];
        }

        $inverse = (1 / $home) + (1 / $draw) + (1 / $away);

        return [
            'available' => true,
            'home_probability' => round((1 / $home) / $inverse, 4),
            'draw_probability' => round((1 / $draw) / $inverse, 4),
            'away_probability' => round((1 / $away) / $inverse, 4),
            'over_2_5_probability' => $over !== null ? round(1 / $over, 4) : null,
            'overround' => round($inverse, 4),
        ];
    }

    private function numericOdd(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $odd = (float) $value;

        return $odd > 1.0 ? $odd : null;
    }

    private function leagueContext(League $league, Carbon $before): array
    {
        $rows = Fixture::query()
            ->selectRaw('COUNT(*) as sample_size, AVG(home_score) as avg_home_goals, AVG(away_score) as avg_away_goals')
            ->selectRaw('SUM(CASE WHEN home_score > away_score THEN 1 ELSE 0 END) as home_wins')
            ->selectRaw('SUM(CASE WHEN home_score = away_score THEN 1 ELSE 0 END) as draws')
            ->selectRaw('SUM(CASE WHEN home_score + away_score >= 3 THEN 1 ELSE 0 END) as over_2_5')
            ->selectRaw('SUM(CASE WHEN home_score > 0 AND away_score > 0 THEN 1 ELSE 0 END) as btts')
            ->where('league_id', $league->id)
            ->where('status', 'finished')
            ->whereNotNull('home_score')
            ->whereNotNull('away_score')
            ->where('kickoff_at', '<', $before)
            ->first();

        $sample = (int) ($rows->sample_size ?? 0);

        $averageHome = $sample > 0 ? (float) $rows->avg_home_goals : 0.0;
        $averageAway = $sample > 0 ? (float) $rows->avg_away_goals : 0.0;
        $homeWins = (int) ($rows->home_wins ?? 0);
        $draws = (int) ($rows->draws ?? 0);
        $over25 = (int) ($rows->over_2_5 ?? 0);
        $btts = (int) ($rows->btts ?? 0);

        // A tiny sample can be dominated by a single high-scoring fixture (e.g.
        // one 8-0 result) and produce a league average the model rejects or
        // over-weights. Fall back to the generic prior until there is enough
        // history, then clamp to a realistic per-match range.
        $hasReliableSample = $sample >= 10;

        if (! $hasReliableSample) {
            $averageHome = 0.0;
            $averageAway = 0.0;
        }

        // The outright rates drive the engine's calibration base. A league
        // with one or two finished fixtures can report a 100% home-win rate
        // or a 0% draw rate, which would drag every prediction toward that
        // single result. Send null until the sample is meaningful so the
        // engine falls back to its long-run base rates.
        return [
            'avg_home_goals' => $this->clampLeagueAverage($averageHome, 1.45),
            'avg_away_goals' => $this->clampLeagueAverage($averageAway, 1.15),
            'avg_total_goals' => round($this->clampLeagueAverage($averageHome, 1.45) + $this->clampLeagueAverage($averageAway, 1.15), 3),
            'home_win_rate' => $hasReliableSample ? round($homeWins / $sample, 3) : null,
            'draw_rate' => $hasReliableSample ? round($draws / $sample, 3) : null,
            'over_2_5_rate' => $hasReliableSample ? round($over25 / $sample, 3) : null,
            'btts_rate' => $hasReliableSample ? round($btts / $sample, 3) : null,
            'sample_size' => $sample,
        ];
    }

    /**
     * Keep a league scoring rate within the range the prediction engine accepts.
     */
    private function clampLeagueAverage(float $value, float $default): float
    {
        if ($value < 0.1) {
            return $default;
        }

        return round(min(max($value, 0.2), 4.5), 3);
    }

    /**
     * Is the xG sample dense enough to trust more than the goals sample?
     */
    private function covered(int $withData, int $matches): bool
    {
        return $withData >= 4 && $withData >= (int) ceil($matches * 0.6);
    }

    private function injuryCount(Team $team, Carbon $before): int
    {
        $fixture = Fixture::query()
            ->where('kickoff_at', '<', $before)
            ->where(function ($query) use ($team): void {
                $query->where('home_team_id', $team->id)
                    ->orWhere('away_team_id', $team->id);
            })
            ->latest('kickoff_at')
            ->first();

        if (! $fixture || ! $fixture->external_payload) {
            return 0;
        }

        $injuries = $fixture->external_payload['injuries'] ?? [];
        if (! is_array($injuries)) {
            return 0;
        }

        return count(array_filter($injuries, fn (array $row): bool => (string) ($row['team']['id'] ?? '') === (string) $team->provider_id));
    }

    private function dataSource(Fixture $fixture): string
    {
        $mode = SystemSetting::get('football.data_mode', $this->providerConfigured() ? 'live' : 'demo');

        return $mode === 'live' ? 'provider' : 'demo';
    }

    private function providerConfigured(): bool
    {
        return filled(config('football.active_key'));
    }
}
