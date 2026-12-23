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
            'double_chance' => $this->evaluateDoubleChance($code, $actual),
            'draw_no_bet' => $this->evaluateDrawNoBet($code, $actual),
            'over_under_0_5', 'over_under_1_5', 'over_under_2_5', 'over_under_3_5' => $this->evaluateLine($code, $totalGoals, 'goals'),
            'btts' => [
                ($home > 0 && $away > 0 ? 'yes' : 'no') === $code ? PredictionStatus::Won : PredictionStatus::Lost,
                ($home > 0 && $away > 0) ? 'Both teams scored' : 'At least one team did not score',
            ],
            'ht_result' => $this->evaluateHalfTime($fixture, $code),
            'ht_over_under_1_5' => $this->evaluateHalfTimeLine($fixture, $code),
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
