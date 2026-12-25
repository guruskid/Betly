<?php

namespace App\Services\Prediction;

use App\Enums\FixtureStatus;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\MatchStatistic;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionResult;
use App\Services\PredictionNotificationDispatcher;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PredictionSettlementService
{
    /**
     * How long a fixture settlement lock is held, and how long a competing
     * worker waits before giving up for this cycle.
     */
    private const LOCK_SECONDS = 120;

    private const LOCK_WAIT_SECONDS = 5;

    public function __construct(private readonly PredictionNotificationDispatcher $notifications) {}

    /**
     * Settle every open prediction for a finished fixture. Existing results are
     * immutable: once settled, a prediction is never rewritten.
     *
     * The scheduled job, the repair command and admin actions can target the
     * same fixture at the same time. A per-fixture lock serialises those runs
     * so the unique prediction_results constraint is never raced.
     */
    public function settleFixture(Fixture $fixture, bool $notify = true): int
    {
        if ($fixture->status !== FixtureStatus::Finished || $fixture->home_score === null || $fixture->away_score === null) {
            return 0;
        }

        return $this->withFixtureLock($fixture, fn (): int => $this->settleFixtureLocked($fixture, $notify));
    }

    private function settleFixtureLocked(Fixture $fixture, bool $notify): int
    {
        $settled = 0;
        $settledPredictions = collect();

        DB::transaction(function () use ($fixture, &$settled, $settledPredictions): void {
            $predictions = Prediction::query()
                ->with(['market', 'result'])
                ->where('fixture_id', $fixture->id)
                ->where(function ($query): void {
                    $query->whereDoesntHave('result')
                        ->orWhereHas('result', fn ($result) => $result->where('status', PredictionStatus::Pending->value));
                })
                ->get();

            $statistics = MatchStatistic::query()
                ->where('fixture_id', $fixture->id)
                ->get();

            foreach ($predictions as $prediction) {
                if ($prediction->result && $prediction->result->status->isSettled()) {
                    continue;
                }

                [$status, $actualOutcome] = $this->evaluate($prediction, $fixture, $statistics);

                PredictionResult::updateOrCreate(
                    ['prediction_id' => $prediction->id],
                    [
                        'status' => $status,
                        'actual_outcome' => $actualOutcome,
                        'home_score' => $fixture->home_score,
                        'away_score' => $fixture->away_score,
                        'ht_home_score' => $fixture->ht_home_score,
                        'ht_away_score' => $fixture->ht_away_score,
                        'resolved_at' => now(),
                    ],
                );

                $this->archive($prediction, $fixture, $status, $actualOutcome, $statistics);
                $prediction->update(['locked_at' => $prediction->locked_at ?? now()]);
                $settledPredictions->push($prediction->fresh(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result']));
                $settled++;
            }

            PredictionHistory::pruneStalePendingForFixture($fixture);
        });

        if ($notify) {
            $settledPredictions->each(fn (Prediction $prediction) => $this->notifications->settled($prediction));
        }

        return $settled;
    }

    public function voidFixturePredictions(Fixture $fixture, string $reason): int
    {
        return $this->withFixtureLock($fixture, function () use ($fixture, $reason): int {
            $count = 0;

            DB::transaction(function () use ($fixture, $reason, &$count): void {
                foreach (Prediction::where('fixture_id', $fixture->id)->whereDoesntHave('result')->get() as $prediction) {
                    $result = PredictionResult::firstOrCreate(
                        ['prediction_id' => $prediction->id],
                        [
                            'status' => PredictionStatus::Void,
                            'actual_outcome' => 'Void — '.$reason,
                            'home_score' => $fixture->home_score,
                            'away_score' => $fixture->away_score,
                            'resolved_at' => now(),
                            'notes' => $reason,
                        ],
                    );

                    if (! $result->wasRecentlyCreated) {
                        continue;
                    }

                    $this->archive($prediction, $fixture, PredictionStatus::Void, 'Void — '.$reason, collect());
                    $count++;
                }
            });

            return $count;
        });
    }

    /**
     * Run a settlement mutation under a fixture-scoped lock.
     *
     * If another worker holds the lock the run is skipped for this cycle and
     * the scheduler retries later. If the lock store is unavailable the run
     * continues unlocked rather than leaving predictions unsettled; that is
     * the pre-existing behaviour and is still protected by the unique index.
     */
    private function withFixtureLock(Fixture $fixture, Closure $callback): int
    {
        $lock = null;

        try {
            $lock = Cache::lock('prediction-settlement:fixture:'.$fixture->id, self::LOCK_SECONDS);
            $lock->block(self::LOCK_WAIT_SECONDS);
        } catch (LockTimeoutException) {
            Log::info('Prediction settlement skipped; another worker holds the fixture lock', [
                'fixture_id' => $fixture->id,
            ]);

            return 0;
        } catch (Throwable $exception) {
            Log::warning('Prediction settlement lock unavailable; continuing without a lock', [
                'fixture_id' => $fixture->id,
                'error' => $exception->getMessage(),
            ]);

            $lock = null;
        }

        try {
            return $callback();
        } finally {
            $lock?->release();
        }
    }

    /**
     * @param  Collection<int, MatchStatistic>  $statistics
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluate(Prediction $prediction, Fixture $fixture, $statistics): array
    {
        $home = (int) $fixture->home_score;
        $away = (int) $fixture->away_score;
        $totalGoals = $home + $away;
        $market = $prediction->market->code;
        $code = $prediction->outcome_code;
        $actual = $this->fullTimeResult($home, $away);

        return match ($market) {
            'match_result' => [$code === $actual ? PredictionStatus::Won : PredictionStatus::Lost, $this->resultLabel($actual)],
            'double_chance' => $this->evaluateDoubleChance($code, $this->doubleChanceResult($fixture, $home, $away)),
            'double_chance_1up' => $this->evaluateDoubleChance1up($code, $actual),
            'draw_no_bet' => $this->evaluateDrawNoBet($code, $actual),
            'over_under_0_5', 'over_under_1_5', 'over_under_2_5', 'over_under_3_5', 'over_under_4_5', 'over_under_5_5' => $this->evaluateLine($code, $totalGoals, 'goals'),
            'home_win_either_half' => $this->evaluateWinEitherHalf($fixture, $code, 'home'),
            'away_win_either_half' => $this->evaluateWinEitherHalf($fixture, $code, 'away'),
            'both_halves_under_1_5' => $this->evaluateBothHalvesUnder15($fixture, $code),
            'draw_or_btts' => $this->evaluateDrawOrBtts($code, $home, $away, $actual),
            'home_win_to_nil' => $this->evaluateWinToNil($code, $home, $away, 'home'),
            'away_win_to_nil' => $this->evaluateWinToNil($code, $home, $away, 'away'),
            'excluded_goals_home' => $this->evaluateExcludedGoals($code, $home, 'home goals'),
            'excluded_goals_away' => $this->evaluateExcludedGoals($code, $away, 'away goals'),
            'excluded_goals_first_half' => $this->evaluateFirstHalfExcludedGoals($fixture, $code),
            'home_team_goals' => $this->evaluateTotalLine($code, $home, $prediction->line, 'home goals'),
            'away_team_goals' => $this->evaluateTotalLine($code, $away, $prediction->line, 'away goals'),
            'second_half_result' => $this->evaluateSecondHalf($fixture, $code),
            'highest_scoring_half' => $this->evaluateHighestScoringHalf($fixture, $code),
            'home_clean_sheet' => [
                (($away === 0 ? 'yes' : 'no') === $code) ? PredictionStatus::Won : PredictionStatus::Lost,
                $away === 0 ? 'Home clean sheet' : 'Home conceded',
            ],
            'point_spread' => $this->evaluatePointSpread($code, $fixture, $prediction->line, $home, $away),
            'handicap' => $this->evaluateSpread($code, $home - $away, $prediction->line, $home, $away),
            'total_points' => $this->evaluateTotalPoints($code, $fixture, $prediction->line, $home + $away),
            'total_runs' => $this->evaluateTotalLine($code, $home + $away, $prediction->line, 'runs'),
            'team_runs' => $this->evaluateTotalLine($code, $home, $prediction->line, 'home runs'),
            'team_points' => $this->evaluateTotalLine($code, $home, $prediction->line, 'home points'),
            'total_free_throws' => $this->evaluateFreeThrowsLine($code, $prediction->line, $fixture),
            'ht_total_points' => $this->evaluateHalfTimeTotalLine($code, $prediction->line, $fixture),
            'first_game_total_points' => $this->evaluateFirstGameTotalLine($code, $prediction->line, $fixture),
            'total_rounds' => $this->evaluateBoxingTotalRounds($fixture, $code, $prediction->line),
            'fight_goes_distance' => $this->evaluateFightGoesDistance($fixture, $code),
            'set_winner' => $this->evaluateFirstSetWinner($fixture, $code),
            'total_sets' => $this->evaluateTotalLine($code, $home + $away, $prediction->line, 'sets'),
            'total_games' => $this->evaluateTennisTotalGames($fixture, $code, $prediction->line),
            'game_handicap' => $this->evaluateTennisGameHandicap($fixture, $code, $prediction->line),
            'btts' => [
                ($home > 0 && $away > 0 ? 'yes' : 'no') === $code ? PredictionStatus::Won : PredictionStatus::Lost,
                ($home > 0 && $away > 0) ? 'Both teams scored' : 'At least one team did not score',
            ],
            'ht_result' => $this->evaluateHalfTime($fixture, $code),
            'ht_over_under_0_5', 'ht_over_under_1_5', 'ht_over_under_2_5', 'ht_over_under_3_5' => $this->evaluateHalfTimeLine($fixture, $code),
            'home_team_streak_3' => [PredictionStatus::Void, 'Goal timeline unavailable'],
            'away_team_streak_3' => [PredictionStatus::Void, 'Goal timeline unavailable'],
            'any_team_streak_3' => [PredictionStatus::Void, 'Goal timeline unavailable'],
            'home_or_over_2_5' => $this->evaluateResultOrOver($code, $actual, $totalGoals, 2.5, 'home'),
            'draw_or_over_2_5' => $this->evaluateResultOrOver($code, $actual, $totalGoals, 2.5, 'draw'),
            'away_or_over_2_5' => $this->evaluateResultOrOver($code, $actual, $totalGoals, 2.5, 'away'),
            'double_chance_under_4_5' => $this->evaluateDoubleChanceTotalLine($code, $actual, $totalGoals, 4.5, false),
            'double_chance_over_4_5' => $this->evaluateDoubleChanceTotalLine($code, $actual, $totalGoals, 4.5, true),
            'ht_double_chance' => $this->evaluateHalfTimeDoubleChance($fixture, $code),
            'second_half_double_chance' => $this->evaluateSecondHalfDoubleChance($fixture, $code),
            'multigoals' => $this->evaluateGoalRange($code, $totalGoals),
            'home_multigoals' => $this->evaluateGoalRange($code, $home),
            'away_multigoals' => $this->evaluateGoalRange($code, $away),
            'second_half_multigoals' => $this->evaluateSecondHalfGoalRange($fixture, $code),
            'home_lead_by_one' => [PredictionStatus::Void, 'Goal timeline unavailable'],
            'away_lead_by_one' => [PredictionStatus::Void, 'Goal timeline unavailable'],
            'first_leg_checkout_total' => $this->evaluateFirstLegCheckoutTotal($fixture, $code, $prediction->line),
            'htft' => $this->evaluateHalfTimeFullTime($fixture, $code),
            'correct_score' => [
                $code === "{$home}_{$away}" ? PredictionStatus::Won : PredictionStatus::Lost,
                "{$home}-{$away}",
            ],
            'corners_over_under' => $this->evaluateStatisticLine(
                $code,
                (int) $statistics->sum('corners'),
                'corners',
                $statistics->count() < 2 || $statistics->contains(fn (MatchStatistic $stat): bool => $stat->corners === null),
            ),
            'cards_over_under' => $this->evaluateStatisticLine(
                $code,
                (int) $statistics->sum(fn (MatchStatistic $stat): int => (int) ($stat->yellow_cards ?? 0) + (int) ($stat->red_cards ?? 0)),
                'cards',
                $statistics->count() < 2 || $statistics->contains(
                    fn (MatchStatistic $stat): bool => $stat->yellow_cards === null && $stat->red_cards === null,
                ),
            ),
            default => [PredictionStatus::Void, 'Unsupported settlement market'],
        };
    }

    private function fullTimeResult(int $home, int $away): string
    {
        return $home > $away ? 'home' : ($home === $away ? 'draw' : 'away');
    }

    /**
     * Ice-hockey double chance settles on regulation time, even when the
     * game is decided later in overtime or a shootout.
     */
    private function doubleChanceResult(Fixture $fixture, int $home, int $away): string
    {
        if ((string) $fixture->sport === 'ice_hockey') {
            $regulationHome = data_get($fixture->external_payload, 'hockey_stats.regulation_home');
            $regulationAway = data_get($fixture->external_payload, 'hockey_stats.regulation_away');

            if (is_numeric($regulationHome) && is_numeric($regulationAway)) {
                return $this->fullTimeResult((int) $regulationHome, (int) $regulationAway);
            }
        }

        return $this->fullTimeResult($home, $away);
    }

    private function resultLabel(string $code): string
    {
        return match ($code) {
            'home' => 'Home Win',
            'draw' => 'Draw',
            'away' => 'Away Win',
            default => 'Unknown',
        };
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateDoubleChance(string $code, string $actual): array
    {
        $covered = match ($code) {
            'home_or_draw' => ['home', 'draw'],
            'home_or_away' => ['home', 'away'],
            'draw_or_away' => ['draw', 'away'],
            default => [],
        };

        return [
            in_array($actual, $covered, true) ? PredictionStatus::Won : PredictionStatus::Lost,
            $this->resultLabel($actual),
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateDoubleChance1up(string $code, string $actual): array
    {
        $covered = match ($code) {
            'home_or_draw' => ['home', 'draw'],
            'draw_or_away' => ['draw', 'away'],
            default => [],
        };

        if (in_array($actual, $covered, true)) {
            return [PredictionStatus::Won, $this->resultLabel($actual)];
        }

        // The selected side may still have led by one before losing. Without
        // the goal timeline that case cannot be settled from the final score.
        return [PredictionStatus::Void, 'Goal timeline unavailable'];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateWinEitherHalf(Fixture $fixture, string $code, string $side): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $htHome = (int) $fixture->ht_home_score;
        $htAway = (int) $fixture->ht_away_score;
        $secondHome = (int) $fixture->home_score - $htHome;
        $secondAway = (int) $fixture->away_score - $htAway;

        $wonFirst = $side === 'home' ? $htHome > $htAway : $htAway > $htHome;
        $wonSecond = $side === 'home' ? $secondHome > $secondAway : $secondAway > $secondHome;
        $covered = $wonFirst || $wonSecond;
        $actual = $covered ? 'yes' : 'no';

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            $side.' won '.($wonFirst ? 'first half' : '').($wonFirst && $wonSecond ? ' and ' : '').($wonSecond ? 'second half' : ''),
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateBothHalvesUnder15(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $htHome = (int) $fixture->ht_home_score;
        $htAway = (int) $fixture->ht_away_score;
        $firstHalfGoals = $htHome + $htAway;
        $secondHalfGoals = ((int) $fixture->home_score - $htHome) + ((int) $fixture->away_score - $htAway);
        $covered = $firstHalfGoals <= 1 && $secondHalfGoals <= 1;
        $actual = $covered ? 'yes' : 'no';

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            "Halves {$firstHalfGoals} and {$secondHalfGoals} goals",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateDrawOrBtts(string $code, int $home, int $away, string $actual): array
    {
        $covered = $actual === 'draw' || ($home > 0 && $away > 0);
        $actualCode = $covered ? 'yes' : 'no';

        return [
            $code === $actualCode ? PredictionStatus::Won : PredictionStatus::Lost,
            "{$home}-{$away}",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateWinToNil(string $code, int $home, int $away, string $side): array
    {
        $covered = $side === 'home'
            ? ($home > $away && $away === 0)
            : ($away > $home && $home === 0);
        $actual = $covered ? 'yes' : 'no';

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            "{$home}-{$away}",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateExcludedGoals(string $code, int $goals, string $unit): array
    {
        $won = match ($code) {
            '0' => $goals !== 0,
            '1' => $goals !== 1,
            '2' => $goals !== 2,
            '3plus' => $goals < 3,
            default => false,
        };

        return [
            $won ? PredictionStatus::Won : PredictionStatus::Lost,
            "{$goals} {$unit}",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateFirstHalfExcludedGoals(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        return $this->evaluateExcludedGoals(
            $code,
            (int) $fixture->ht_home_score + (int) $fixture->ht_away_score,
            'first-half goals',
        );
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateBoxingTotalRounds(Fixture $fixture, string $code, ?float $line): array
    {
        $total = data_get($fixture->external_payload, 'boxing_stats.total_rounds');

        if (! is_numeric($total)) {
            return [PredictionStatus::Void, 'Boxing round total unavailable'];
        }

        return $this->evaluateTotalLine($code, (int) $total, $line, 'rounds');
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateFightGoesDistance(Fixture $fixture, string $code): array
    {
        $wentDistance = data_get($fixture->external_payload, 'boxing_stats.went_distance');

        if (is_bool($wentDistance) || $wentDistance === 0 || $wentDistance === 1) {
            $actual = $wentDistance ? 'yes' : 'no';

            return [
                $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
                $wentDistance ? 'Fight went the distance' : 'Fight ended early',
            ];
        }

        $total = data_get($fixture->external_payload, 'boxing_stats.total_rounds');
        $scheduled = data_get($fixture->external_payload, 'boxing_stats.scheduled_rounds');

        if (is_numeric($total) && is_numeric($scheduled) && (int) $scheduled > 0) {
            $covered = (int) $total >= (int) $scheduled;
            $actual = $covered ? 'yes' : 'no';

            return [
                $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
                "{$total} of {$scheduled} rounds",
            ];
        }

        return [PredictionStatus::Void, 'Boxing round total unavailable'];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateFirstSetWinner(Fixture $fixture, string $code): array
    {
        $sets = $this->tennisSetScores($fixture);

        if ($sets === []) {
            return [PredictionStatus::Void, 'Tennis set scores unavailable'];
        }

        [$homeGames, $awayGames] = $sets[0];
        $actual = $homeGames > $awayGames ? 'home' : 'away';

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            "1st set {$homeGames}-{$awayGames}",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateTennisTotalGames(Fixture $fixture, string $code, ?float $line): array
    {
        $sets = $this->tennisSetScores($fixture);
        $total = data_get($fixture->external_payload, 'tennis_stats.total_games');

        if (! is_numeric($total) && $sets !== []) {
            $total = array_sum(array_map(fn (array $set): int => $set[0] + $set[1], $sets));
        }

        if (! is_numeric($total)) {
            return [PredictionStatus::Void, 'Tennis game totals unavailable'];
        }

        return $this->evaluateTotalLine($code, (int) $total, $line, 'games');
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateTennisGameHandicap(Fixture $fixture, string $code, ?float $line): array
    {
        $sets = $this->tennisSetScores($fixture);
        $homeGames = data_get($fixture->external_payload, 'tennis_stats.home_games');
        $awayGames = data_get($fixture->external_payload, 'tennis_stats.away_games');

        if ((! is_numeric($homeGames) || ! is_numeric($awayGames)) && $sets !== []) {
            $homeGames = array_sum(array_map(fn (array $set): int => $set[0], $sets));
            $awayGames = array_sum(array_map(fn (array $set): int => $set[1], $sets));
        }

        if (! is_numeric($homeGames) || ! is_numeric($awayGames)) {
            return [PredictionStatus::Void, 'Tennis game totals unavailable'];
        }

        return $this->evaluateSpread(
            $code,
            (int) $homeGames - (int) $awayGames,
            $line,
            (int) $homeGames,
            (int) $awayGames,
        );
    }

    /**
     * @return array<int, array{0: int, 1: int}>
     */
    private function tennisSetScores(Fixture $fixture): array
    {
        $scores = data_get($fixture->external_payload, 'tennis_stats.set_scores');

        if (! is_array($scores)) {
            return [];
        }

        $sets = [];

        foreach ($scores as $set) {
            if (! is_array($set)) {
                continue;
            }

            $home = $set['home'] ?? ($set[0] ?? null);
            $away = $set['away'] ?? ($set[1] ?? null);

            if (is_numeric($home) && is_numeric($away)) {
                $sets[] = [(int) $home, (int) $away];
            }
        }

        return $sets;
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateFirstLegCheckoutTotal(Fixture $fixture, string $code, ?float $line): array
    {
        $checkout = data_get($fixture->external_payload, 'darts_stats.first_leg_checkout_total');

        if (! is_numeric($checkout)) {
            return [PredictionStatus::Void, 'First-leg checkout total unavailable'];
        }

        $threshold = $line ?? 40.5;
        $won = $code === 'under'
            ? (float) $checkout < $threshold
            : ((float) $checkout > $threshold);

        return [
            $won ? PredictionStatus::Won : PredictionStatus::Lost,
            'First-leg checkout '.$checkout,
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateGoalRange(string $code, int $goals): array
    {
        if (preg_match('/^(\d+)_(\d+)$/', $code, $range) !== 1) {
            return [PredictionStatus::Void, 'Invalid goal range'];
        }

        $won = $goals >= (int) $range[1] && $goals <= (int) $range[2];

        return [
            $won ? PredictionStatus::Won : PredictionStatus::Lost,
            "{$goals} goals",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateSecondHalfGoalRange(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $goals = ((int) $fixture->home_score - (int) $fixture->ht_home_score)
            + ((int) $fixture->away_score - (int) $fixture->ht_away_score);

        return $this->evaluateGoalRange($code, $goals);
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateHalfTimeDoubleChance(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $actual = $this->fullTimeResult((int) $fixture->ht_home_score, (int) $fixture->ht_away_score);

        return $this->evaluateDoubleChance($code, $actual);
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateSecondHalfDoubleChance(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $homeSecondHalf = (int) $fixture->home_score - (int) $fixture->ht_home_score;
        $awaySecondHalf = (int) $fixture->away_score - (int) $fixture->ht_away_score;
        $actual = $this->fullTimeResult($homeSecondHalf, $awaySecondHalf);

        return $this->evaluateDoubleChance($code, $actual);
    }

    private function evaluateDrawNoBet(string $code, string $actual): array
    {
        if ($actual === 'draw') {
            return [PredictionStatus::Void, 'Draw — stake returned'];
        }

        $expected = str_starts_with($code, 'home') ? 'home' : 'away';

        return [
            $actual === $expected ? PredictionStatus::Won : PredictionStatus::Lost,
            $this->resultLabel($actual),
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateResultOrOver(string $code, string $actual, int $totalGoals, float $line, string $side): array
    {
        $covered = $actual === $side || $totalGoals > $line;
        $won = $code === 'yes' ? $covered : ! $covered;

        return [
            $won ? PredictionStatus::Won : PredictionStatus::Lost,
            $this->resultLabel($actual).", {$totalGoals} goals",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateDoubleChanceTotalLine(string $code, string $actual, int $totalGoals, float $line, bool $wantOver): array
    {
        $covered = match ($code) {
            'home_or_draw' => in_array($actual, ['home', 'draw'], true),
            'home_or_away' => in_array($actual, ['home', 'away'], true),
            'draw_or_away' => in_array($actual, ['draw', 'away'], true),
            default => false,
        };
        $totalMatches = $wantOver ? $totalGoals > $line : $totalGoals < $line;

        return [
            $covered && $totalMatches ? PredictionStatus::Won : PredictionStatus::Lost,
            $this->resultLabel($actual).", {$totalGoals} goals",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateSpread(string $code, int $margin, ?float $line, int $home, int $away): array
    {
        if ($line === null) {
            return [PredictionStatus::Void, 'Spread line unavailable'];
        }

        if (abs((float) $margin - $line) < 1e-9) {
            return [PredictionStatus::Void, 'Push on spread line '.$line];
        }

        $homeWon = $margin > $line;
        $won = $code === 'away' ? ! $homeWon : $homeWon;

        return [
            $won ? PredictionStatus::Won : PredictionStatus::Lost,
            "Score {$home}-{$away}, margin {$margin} vs spread line {$line}",
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateTotalLine(string $code, int $total, ?float $line, string $unit): array
    {
        if ($line === null) {
            return [PredictionStatus::Void, 'Total line unavailable'];
        }

        if (abs((float) $total - $line) < 1e-9) {
            return [PredictionStatus::Void, 'Push on total line '.$line];
        }

        $isOver = str_starts_with(strtolower($code), 'over');
        $won = $isOver ? $total > $line : $total < $line;

        return [$won ? PredictionStatus::Won : PredictionStatus::Lost, "{$total} {$unit} vs line {$line}"];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateLine(string $code, int $total, string $unit): array
    {
        $line = $this->lineFromCode($code);
        if ($line === null) {
            return [PredictionStatus::Void, 'Settlement line unavailable'];
        }

        $isOver = str_starts_with($code, 'over');
        $won = $isOver ? $total > $line : $total < $line;

        return [$won ? PredictionStatus::Won : PredictionStatus::Lost, $total.' '.$unit];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateStatisticLine(string $code, int $total, string $unit, bool $noData): array
    {
        if ($noData) {
            return [PredictionStatus::Void, 'Match statistics unavailable'];
        }

        return $this->evaluateLine($code, $total, $unit);
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluatePointSpread(string $code, Fixture $fixture, ?float $line, int $home, int $away): array
    {
        if ((string) $fixture->sport === 'table_tennis') {
            $homePoints = data_get($fixture->external_payload, 'table_tennis_stats.home_points');
            $awayPoints = data_get($fixture->external_payload, 'table_tennis_stats.away_points');

            if (! is_numeric($homePoints) || ! is_numeric($awayPoints)) {
                return [PredictionStatus::Void, 'Table-tennis point statistics unavailable'];
            }

            return $this->evaluateSpread($code, (int) $homePoints - (int) $awayPoints, $line, (int) $homePoints, (int) $awayPoints);
        }

        return $this->evaluateSpread($code, $home - $away, $line, $home, $away);
    }

    private function evaluateTotalPoints(string $code, Fixture $fixture, ?float $line, int $fallbackTotal): array
    {
        if ((string) $fixture->sport === 'table_tennis') {
            $total = data_get($fixture->external_payload, 'table_tennis_stats.total_points');

            if (! is_numeric($total)) {
                return [PredictionStatus::Void, 'Table-tennis point statistics unavailable'];
            }

            return $this->evaluateTotalLine($code, (int) $total, $line, 'points');
        }

        return $this->evaluateTotalLine($code, $fallbackTotal, $line, 'points');
    }

    private function evaluateFirstGameTotalLine(string $code, ?float $line, Fixture $fixture): array
    {
        $homeSetPoints = data_get($fixture->external_payload, 'table_tennis_stats.home_set_points');
        $awaySetPoints = data_get($fixture->external_payload, 'table_tennis_stats.away_set_points');

        if (! is_array($homeSetPoints) || ! is_array($awaySetPoints)
            || ! is_numeric($homeSetPoints[0] ?? null) || ! is_numeric($awaySetPoints[0] ?? null)) {
            return [PredictionStatus::Void, 'First-game point statistics unavailable'];
        }

        return $this->evaluateTotalLine(
            $code,
            (int) $homeSetPoints[0] + (int) $awaySetPoints[0],
            $line,
            'first-game points',
        );
    }

    private function evaluateHighestScoringHalf(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $firstHalf = (int) $fixture->ht_home_score + (int) $fixture->ht_away_score;
        $secondHalf = ((int) $fixture->home_score - (int) $fixture->ht_home_score)
            + ((int) $fixture->away_score - (int) $fixture->ht_away_score);
        $actual = $secondHalf > $firstHalf ? 'second_half' : ($firstHalf > $secondHalf ? 'first_half' : 'tie');

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            "1st half {$firstHalf}, 2nd half {$secondHalf}",
        ];
    }

    private function evaluateSecondHalf(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $homeSecondHalf = (int) $fixture->home_score - (int) $fixture->ht_home_score;
        $awaySecondHalf = (int) $fixture->away_score - (int) $fixture->ht_away_score;
        $actual = $this->fullTimeResult($homeSecondHalf, $awaySecondHalf);

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            '2nd half '.$this->resultLabel($actual)." ({$homeSecondHalf}-{$awaySecondHalf})",
        ];
    }

    private function evaluateHalfTimeTotalLine(string $code, ?float $line, Fixture $fixture): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        return $this->evaluateTotalLine(
            $code,
            (int) $fixture->ht_home_score + (int) $fixture->ht_away_score,
            $line,
            'first-half points',
        );
    }

    private function evaluateFreeThrowsLine(string $code, ?float $line, Fixture $fixture): array
    {
        $total = data_get($fixture->external_payload, 'basketball_stats.free_throws_made.total');

        if (! is_numeric($total)) {
            return [PredictionStatus::Void, 'Free throw statistics unavailable'];
        }

        return $this->evaluateTotalLine($code, (int) $total, $line, 'free throws');
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateHalfTime(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $actual = $this->fullTimeResult((int) $fixture->ht_home_score, (int) $fixture->ht_away_score);

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            'HT '.$this->resultLabel($actual),
        ];
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateHalfTimeLine(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        return $this->evaluateLine($code, (int) $fixture->ht_home_score + (int) $fixture->ht_away_score, 'HT goals');
    }

    /**
     * @return array{0: PredictionStatus, 1: string}
     */
    private function evaluateHalfTimeFullTime(Fixture $fixture, string $code): array
    {
        if ($fixture->ht_home_score === null || $fixture->ht_away_score === null) {
            return [PredictionStatus::Void, 'Half-time score unavailable'];
        }

        $ht = $this->fullTimeResult((int) $fixture->ht_home_score, (int) $fixture->ht_away_score);
        $ft = $this->fullTimeResult((int) $fixture->home_score, (int) $fixture->away_score);
        $actual = "{$ht}_{$ft}";

        return [
            $code === $actual ? PredictionStatus::Won : PredictionStatus::Lost,
            strtoupper($ht).' / '.strtoupper($ft),
        ];
    }

    private function lineFromCode(string $code): ?float
    {
        if (preg_match('/_(?:over|under)_([0-9]+)_([0-9]+)/', $code, $matches)) {
            return (float) ($matches[1].'.'.$matches[2]);
        }

        if (preg_match('/(?:over|under)_([0-9]+)_([0-9]+)/', $code, $matches)) {
            return (float) ($matches[1].'.'.$matches[2]);
        }

        return null;
    }

    private function archive(Prediction $prediction, Fixture $fixture, PredictionStatus $status, string $actualOutcome, $statistics): void
    {
        if (! $prediction->is_recommended) {
            return;
        }

        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam']);

        $history = PredictionHistory::firstOrNew(['prediction_id' => $prediction->id]);

        if ($history->exists && $history->status?->isSettled()) {
            return;
        }

        if (! $history->exists) {
            $history->fill([
                'fixture_id' => $fixture->id,
                'league_id' => $fixture->league_id,
                'sport' => $fixture->sport ?: ($fixture->league->sport ?? 'football'),
                'fixture_label' => $fixture->fixtureLabel(),
                'league_name' => $fixture->league->name,
                'market_name' => $prediction->market->name,
                'market_category' => $prediction->market->category,
                'outcome_label' => $prediction->outcome_label,
                'probability' => $prediction->probability,
                'confidence' => $prediction->confidence->value,
                'kickoff_at' => $fixture->kickoff_at,
            ]);
        }

        $snapshot = $history->snapshot ?? [
            'fixture' => $fixture->fixtureLabel(),
            'league' => $fixture->league->name,
            'market' => $prediction->market->name,
            'market_code' => $prediction->market->code,
            'prediction' => $prediction->outcome_label,
            'outcome_code' => $prediction->outcome_code,
            'probability' => (float) $prediction->probability,
            'confidence' => $prediction->confidence->value,
            'model_version' => $prediction->model_version,
        ];

        $snapshot['score'] = ['home' => $fixture->home_score, 'away' => $fixture->away_score];
        $snapshot['half_time'] = ['home' => $fixture->ht_home_score, 'away' => $fixture->ht_away_score];
        $snapshot['actual_outcome'] = $actualOutcome;
        $snapshot['statistics'] = $statistics->map(fn (MatchStatistic $stat): array => [
            'team_id' => $stat->team_id,
            'corners' => $stat->corners,
            'cards' => (int) ($stat->yellow_cards ?? 0) + (int) ($stat->red_cards ?? 0),
        ])->all();

        $history->fill([
            'status' => $status->value,
            'settled_at' => now(),
            'snapshot' => $snapshot,
        ])->save();

        PredictionHistory::markPrimaryForFixture($fixture);
    }
}
