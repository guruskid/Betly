<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Models\League;
use App\Models\SystemSetting;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FixtureFeatureBuilder
{
    private const RECENT_MATCHES = 10;

    /** @var array<int, bool> */
    private array $leagueFreeThrowCoverage = [];

    /** @var array<int, bool> */
    private array $leagueTableTennisCoverage = [];

    public function __construct(private readonly LeagueTableResolver $leagueTable) {}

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

        $sport = (string) ($fixture->sport ?: ($fixture->league->sport ?? 'football'));

        return [
            'fixture' => [
                'fixture_id' => $fixture->id,
                'home_team' => $fixture->homeTeam->name,
                'away_team' => $fixture->awayTeam->name,
                'league' => $fixture->league->name,
                'sport' => $sport,
                'kickoff_at' => $kickoff->toIso8601String(),
                'data_source' => $this->dataSource($fixture),
                'round' => $fixture->round,
                'tournament' => data_get($fixture->external_payload, 'tournament'),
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
        $freeThrowsFor = 0.0;
        $freeThrowsAgainst = 0.0;
        $freeThrowMatches = 0;
        $freeThrowRecentFor = 0.0;
        $freeThrowWeight = 0.0;
        $rallyPointsFor = 0.0;
        $rallyPointsAgainst = 0.0;
        $rallyMatches = 0;
        $rallyRecentFor = 0.0;
        $rallyWeight = 0.0;
        $firstGameFor = 0.0;
        $firstGameAgainst = 0.0;
        $firstGameMatches = 0;
        $firstGameRecentFor = 0.0;
        $firstGameWeight = 0.0;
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

            $freeThrows = data_get($match->external_payload, 'basketball_stats.free_throws_made');
            if (is_array($freeThrows)
                && is_numeric($freeThrows['home'] ?? null)
                && is_numeric($freeThrows['away'] ?? null)) {
                $homeFreeThrows = (float) $freeThrows['home'];
                $awayFreeThrows = (float) $freeThrows['away'];
                $teamFreeThrows = $isHome ? $homeFreeThrows : $awayFreeThrows;
                $opponentFreeThrows = $isHome ? $awayFreeThrows : $homeFreeThrows;
                $freeThrowsFor += $teamFreeThrows;
                $freeThrowsAgainst += $opponentFreeThrows;
                $freeThrowMatches++;
                $freeThrowWeight += $weight;
                $freeThrowRecentFor += $teamFreeThrows * $weight;
            }

            $tableTennis = data_get($match->external_payload, 'table_tennis_stats');
            if (is_array($tableTennis)
                && is_numeric($tableTennis['home_points'] ?? null)
                && is_numeric($tableTennis['away_points'] ?? null)) {
                $homeRallyPoints = (float) $tableTennis['home_points'];
                $awayRallyPoints = (float) $tableTennis['away_points'];
                $teamRallyPoints = $isHome ? $homeRallyPoints : $awayRallyPoints;
                $opponentRallyPoints = $isHome ? $awayRallyPoints : $homeRallyPoints;
                $rallyPointsFor += $teamRallyPoints;
                $rallyPointsAgainst += $opponentRallyPoints;
                $rallyMatches++;
                $rallyWeight += $weight;
                $rallyRecentFor += $teamRallyPoints * $weight;

                $homeSetPoints = $tableTennis['home_set_points'] ?? null;
                $awaySetPoints = $tableTennis['away_set_points'] ?? null;

                if (is_array($homeSetPoints) && is_array($awaySetPoints)
                    && is_numeric($homeSetPoints[0] ?? null) && is_numeric($awaySetPoints[0] ?? null)) {
                    $homeFirstGame = (float) $homeSetPoints[0];
                    $awayFirstGame = (float) $awaySetPoints[0];
                    $teamFirstGame = $isHome ? $homeFirstGame : $awayFirstGame;
                    $opponentFirstGame = $isHome ? $awayFirstGame : $homeFirstGame;
                    $firstGameFor += $teamFirstGame;
                    $firstGameAgainst += $opponentFirstGame;
                    $firstGameMatches++;
                    $firstGameWeight += $weight;
                    $firstGameRecentFor += $teamFirstGame * $weight;
                }
            }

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
            $position = $this->leagueTable->positionFor($league, $before, $team->id, $fixture?->season);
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
            'free_throws_for' => $freeThrowMatches > 0 ? round($freeThrowsFor, 3) : null,
            'free_throws_against' => $freeThrowMatches > 0 ? round($freeThrowsAgainst, 3) : null,
            'free_throw_matches' => $freeThrowMatches,
            'recent_free_throws_for' => $freeThrowWeight > 0 ? round($freeThrowRecentFor / $freeThrowWeight, 3) : null,
            'rally_points_for' => $rallyMatches > 0 ? round($rallyPointsFor, 3) : null,
            'rally_points_against' => $rallyMatches > 0 ? round($rallyPointsAgainst, 3) : null,
            'rally_matches' => $rallyMatches,
            'recent_rally_points_for' => $rallyWeight > 0 ? round($rallyRecentFor / $rallyWeight, 3) : null,
            'first_game_points_for' => $firstGameMatches > 0 ? round($firstGameFor, 3) : null,
            'first_game_points_against' => $firstGameMatches > 0 ? round($firstGameAgainst, 3) : null,
            'first_game_matches' => $firstGameMatches,
            'recent_first_game_points_for' => $firstGameWeight > 0 ? round($firstGameRecentFor / $firstGameWeight, 3) : null,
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
        $lines = $this->basketballLineFeatures($fixture);
        $darts = $this->dartsMarketFeatures($fixture);
        $boxing = $this->boxingMarketFeatures($fixture);
        $odds = $fixture->external_payload['consensus_odds']
            ?? $fixture->external_payload['odds']
            ?? null;

        if (! is_array($odds)) {
            return [
                'available' => $darts['first_leg_checkout_under_probability'] !== null
                    || $boxing['boxing_total_rounds_over_probability'] !== null
                    || $boxing['boxing_goes_distance_yes_probability'] !== null,
                'home_probability' => null,
                'draw_probability' => null,
                'away_probability' => null,
                'over_2_5_probability' => null,
                'overround' => null,
                ...$lines,
                ...$darts,
                ...$boxing,
            ];
        }

        $home = $this->numericOdd($odds['home'] ?? null);
        $away = $this->numericOdd($odds['away'] ?? null);
        $draw = $this->numericOdd($odds['draw'] ?? null);
        $over = $this->numericOdd($odds['over_2_5'] ?? null);

        if ($home !== null && $away !== null && $draw === null) {
            $inverse = (1 / $home) + (1 / $away);

            return [
                'available' => true,
                'home_probability' => round((1 / $home) / $inverse, 4),
                'draw_probability' => null,
                'away_probability' => round((1 / $away) / $inverse, 4),
                'over_2_5_probability' => null,
                'overround' => round($inverse, 4),
                ...$lines,
                ...$darts,
                ...$boxing,
            ];
        }

        if ($home === null || $draw === null || $away === null) {
            return [
                'available' => false,
                'home_probability' => null,
                'draw_probability' => null,
                'away_probability' => null,
                'over_2_5_probability' => null,
                'overround' => null,
                ...$lines,
                ...$darts,
                ...$boxing,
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
            ...$lines,
            ...$darts,
            ...$boxing,
        ];
    }

    /**
     * @return array{boxing_total_rounds_line: ?float, boxing_total_rounds_over_probability: ?float, boxing_goes_distance_yes_probability: ?float}
     */
    private function boxingMarketFeatures(Fixture $fixture): array
    {
        $empty = [
            'boxing_total_rounds_line' => null,
            'boxing_total_rounds_over_probability' => null,
            'boxing_goes_distance_yes_probability' => null,
        ];

        $boxing = $fixture->external_payload['odds'] ?? null;

        if (! is_array($boxing)) {
            return $empty;
        }

        $totalRounds = $boxing['total_rounds'] ?? null;

        if (is_array($totalRounds)) {
            $over = $this->numericOdd($totalRounds['over'] ?? null);
            $under = $this->numericOdd($totalRounds['under'] ?? null);

            if ($over !== null && $under !== null && is_numeric($totalRounds['line'] ?? null)) {
                $inverse = (1 / $over) + (1 / $under);
                $empty['boxing_total_rounds_line'] = (float) $totalRounds['line'];
                $empty['boxing_total_rounds_over_probability'] = round((1 / $over) / $inverse, 4);
            }
        }

        $distance = $boxing['fight_goes_distance'] ?? null;

        if (is_array($distance)) {
            $yes = $this->numericOdd($distance['yes'] ?? null);
            $no = $this->numericOdd($distance['no'] ?? null);

            if ($yes !== null && $no !== null) {
                $inverse = (1 / $yes) + (1 / $no);
                $empty['boxing_goes_distance_yes_probability'] = round((1 / $yes) / $inverse, 4);
            }
        }

        return $empty;
    }

    /**
     * @return array{first_leg_checkout_under_probability: ?float, first_leg_checkout_line: ?float}
     */
    private function dartsMarketFeatures(Fixture $fixture): array
    {
        $empty = [
            'first_leg_checkout_under_probability' => null,
            'first_leg_checkout_line' => null,
        ];

        $darts = $fixture->external_payload['darts_odds'] ?? null;

        if (! is_array($darts)) {
            return $empty;
        }

        $under = $this->numericOdd($darts['under'] ?? null);
        $over = $this->numericOdd($darts['over'] ?? null);

        if ($under === null || $over === null) {
            return $empty;
        }

        $inverse = (1 / $under) + (1 / $over);

        return [
            'first_leg_checkout_under_probability' => round((1 / $under) / $inverse, 4),
            'first_leg_checkout_line' => is_numeric($darts['line'] ?? null) ? (float) $darts['line'] : 40.5,
        ];
    }

    /**
     * Current bookmaker-main basketball lines synced into the fixture payload.
     *
     * @return array{point_spread_line: ?float, points_total_line: ?float, home_team_points_line: ?float, away_team_points_line: ?float}
     */
    private function basketballLineFeatures(Fixture $fixture): array
    {
        $source = $fixture->external_payload['basketball_odds'] ?? null;
        $result = [
            'point_spread_line' => null,
            'points_total_line' => null,
            'home_team_points_line' => null,
            'away_team_points_line' => null,
            'free_throws_total_line' => null,
        ];

        if (! is_array($source)) {
            return $result;
        }

        foreach (['sportybet', 'bet9ja'] as $bookmaker) {
            $entry = $source[$bookmaker] ?? null;

            if (! is_array($entry)) {
                continue;
            }

            foreach (array_keys($result) as $key) {
                if ($result[$key] === null && isset($entry[$key]) && is_numeric($entry[$key])) {
                    $result[$key] = (float) $entry[$key];
                }
            }
        }

        return $result;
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

        $sport = (string) ($league->sport ?: 'football');
        $hasReliableSample = $sample >= 10;

        if (! $hasReliableSample) {
            $averageHome = 0.0;
            $averageAway = 0.0;
        }

        $freeThrowTotals = [];

        if ($sport === 'basketball') {
            $this->leagueFreeThrowCoverage[$league->id] ??= Fixture::query()
                ->where('league_id', $league->id)
                ->where('external_payload', 'like', '%basketball_stats%')
                ->exists();
        }

        if ($sport === 'basketball' && ($this->leagueFreeThrowCoverage[$league->id] ?? false)) {
            $freeThrowFixtures = Fixture::query()
                ->where('league_id', $league->id)
                ->where('status', 'finished')
                ->where('kickoff_at', '<', $before)
                ->where('external_payload', 'like', '%basketball_stats%')
                ->orderByDesc('kickoff_at')
                ->limit(300)
                ->pluck('external_payload');

            foreach ($freeThrowFixtures as $payload) {
                $total = is_array($payload)
                    ? data_get($payload, 'basketball_stats.free_throws_made.total')
                    : null;

                if (is_numeric($total)) {
                    $freeThrowTotals[] = (float) $total;
                }
            }
        }

        $averageFreeThrows = count($freeThrowTotals) >= 10
            ? round(array_sum($freeThrowTotals) / count($freeThrowTotals), 3)
            : null;
        $tableTennisTotals = [];
        $firstGameTotals = [];

        if ($sport === 'table_tennis') {
            $this->leagueTableTennisCoverage[$league->id] ??= Fixture::query()
                ->where('league_id', $league->id)
                ->where('external_payload', 'like', '%table_tennis_stats%')
                ->exists();
        }

        if ($sport === 'table_tennis' && ($this->leagueTableTennisCoverage[$league->id] ?? false)) {
            $rallyFixtures = Fixture::query()
                ->where('league_id', $league->id)
                ->where('status', 'finished')
                ->where('kickoff_at', '<', $before)
                ->where('external_payload', 'like', '%table_tennis_stats%')
                ->orderByDesc('kickoff_at')
                ->limit(300)
                ->pluck('external_payload');

            foreach ($rallyFixtures as $payload) {
                $total = is_array($payload)
                    ? data_get($payload, 'table_tennis_stats.total_points')
                    : null;

                if (is_numeric($total)) {
                    $tableTennisTotals[] = (float) $total;
                }

                $homeSetPoints = is_array($payload) ? data_get($payload, 'table_tennis_stats.home_set_points') : null;
                $awaySetPoints = is_array($payload) ? data_get($payload, 'table_tennis_stats.away_set_points') : null;

                if (is_array($homeSetPoints) && is_array($awaySetPoints)
                    && is_numeric($homeSetPoints[0] ?? null) && is_numeric($awaySetPoints[0] ?? null)) {
                    $firstGameTotals[] = (float) $homeSetPoints[0] + (float) $awaySetPoints[0];
                }
            }
        }

        $averageTableTennisPoints = count($tableTennisTotals) >= 10
            ? round(array_sum($tableTennisTotals) / count($tableTennisTotals), 3)
            : null;
        $averageFirstGamePoints = count($firstGameTotals) >= 10
            ? round(array_sum($firstGameTotals) / count($firstGameTotals), 3)
            : null;

        // The outright rates drive the engine's calibration base. A league
        // with one or two finished fixtures can report a 100% home-win rate
        // or a 0% draw rate, which would drag every prediction toward that
        // single result. Send null until the sample is meaningful so the
        // engine falls back to its long-run base rates.
        return [
            'avg_home_goals' => $this->clampLeagueAverage($averageHome, 1.62, $sport),
            'avg_away_goals' => $this->clampLeagueAverage($averageAway, 1.32, $sport),
            'avg_total_goals' => round(
                $this->clampLeagueAverage($averageHome, 1.62, $sport)
                + $this->clampLeagueAverage($averageAway, 1.32, $sport),
                3,
            ),
            'home_win_rate' => $hasReliableSample ? round($homeWins / $sample, 3) : null,
            'draw_rate' => $hasReliableSample ? round($draws / $sample, 3) : null,
            'over_2_5_rate' => $hasReliableSample ? round($over25 / $sample, 3) : null,
            'btts_rate' => $hasReliableSample ? round($btts / $sample, 3) : null,
            'avg_total_free_throws' => $averageFreeThrows,
            'avg_total_table_tennis_points' => $averageTableTennisPoints,
            'avg_total_first_game_points' => $averageFirstGamePoints,
            'sample_size' => $sample,
        ];
    }

    private function clampLeagueAverage(float $value, float $default, string $sport): float
    {
        $isFootball = $sport === 'football';
        $minimum = $isFootball ? 0.2 : 0.0;
        $maximum = $isFootball ? 4.5 : 1000.0;

        if ($value < 0.1) {
            return $isFootball ? $default : $this->sportAverageFallback($default, $sport);
        }

        return round(min(max($value, $minimum), $maximum), 3);
    }

    private function sportAverageFallback(float $footballDefault, string $sport): float
    {
        return match ($sport) {
            'basketball' => $footballDefault > 1 ? 106.0 : 101.0,
            'tennis' => 1.0,
            'table_tennis' => $footballDefault > 1 ? 2.4 : 2.0,
            'rugby' => $footballDefault > 1 ? 24.0 : 21.0,
            'ice_hockey' => $footballDefault > 1 ? 3.1 : 2.8,
            'cricket' => $footballDefault > 1 ? 172.0 : 164.0,
            default => $footballDefault,
        };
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
        if (($fixture->sport ?: 'football') !== 'football') {
            return $fixture->is_demo ? 'demo' : 'provider';
        }

        $mode = SystemSetting::get('football.data_mode', $this->providerConfigured() ? 'live' : 'demo');

        return $mode === 'live' ? 'provider' : 'demo';
    }

    private function providerConfigured(): bool
    {
        return filled(config('football.active_key'));
    }
}
