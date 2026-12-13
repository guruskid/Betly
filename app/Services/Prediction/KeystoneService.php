<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the Keystone board: the goal markets the model trusts most, screened
 * for the one risk that actually breaks them — a 0–0.
 *
 * A single Keystone pick is a ~94% call. Combining picks multiplies that
 * probability down (five of them land around 76%), and the board prints the
 * combined figure honestly instead of claiming a near-certainty.
 */
class KeystoneService
{
    /** Markets that express "this match will produce goals". */
    public const MARKET_CODES = ['over_under_0_5', 'over_under_1_5'];

    public function __construct(private readonly PlanAccessService $access) {}

    /**
     * @return array<string, mixed>
     */
    public function board(?User $user): array
    {
        $picks = $this->picks($user, $user !== null && $this->access->hasPremium($user));

        return [
            'generated_at' => now()->toIso8601String(),
            'threshold' => (int) config('keystone.min_score', 90),
            'picks' => $picks,
            'tickets' => [
                $this->ticket('keystone', 'Keystone', $picks, 1),
                $this->ticket('keystone_3', 'Keystone 3', $picks, 3),
                $this->ticket('keystone_5', 'Keystone 5', $picks, 5),
            ],
            'record' => $this->record(),
            'disclaimer' => 'Probabilities, not guarantees. Each leg carries its own risk.',
        ];
    }

    /**
     * Ranked Keystone candidates for the next three days.
     *
     * Keystone draws on goal markets, which live behind Pro. Free accounts
     * and guests still get the board so they can see it exists, but every
     * leg is locked: no outcome, no probability, no combined figure.
     *
     * @return array<int, array<string, mixed>>
     */
    public function picks(?User $user, bool $unlocked = false): array
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = Cache::remember('keystone:board:'.now()->toDateString(), now()->addMinutes(5), function (): array {
            $predictions = Prediction::query()
                ->where('is_recommended', true)
                ->where('probability', '>=', (int) config('keystone.min_probability', 85))
                ->whereHas('market', fn ($market) => $market
                    ->whereIn('code', self::MARKET_CODES)
                    ->where('is_active', true))
                // Keystone is a same-day board: only fixtures that kick off
                // later today, never tomorrow's card.
                ->whereHas('fixture', fn ($fixture) => $fixture
                    ->openForPredictions()
                    ->real()
                    ->whereBetween('kickoff_at', [
                        now()->addMinutes((int) config('football.prediction_cutoff_minutes', 5)),
                        now()->endOfDay(),
                    ]))
                ->with([
                    'market',
                    'fixture.league',
                    'fixture.homeTeam.form' => fn ($form) => $form->latest('played_at')->limit(6),
                    'fixture.awayTeam.form' => fn ($form) => $form->latest('played_at')->limit(6),
                ])
                ->orderByDesc('probability')
                ->limit(80)
                ->get();

            $ranked = $predictions
                ->map(fn (Prediction $prediction): array => $this->scorePick($prediction))
                // A pick that cannot clear the floor is noise, not a Keystone.
                ->filter(fn (array $row): bool => $row['score'] >= (int) config('keystone.min_score', 90))
                // And enough bookmakers must actually price it. All three hide
                // Over 0.5 on the biggest favourites, so an unpriced "sure
                // thing" could never be turned into a code.
                ->filter(fn (array $row): bool => count($row['bookmakers']) >= min(
                    (int) config('keystone.min_bookmakers', 2),
                    max(1, (int) $row['bookmakers_checked']),
                ))
                ->sortByDesc('score')
                ->values();

            return $this->withoutDuplicateFixtures($ranked)
                ->take((int) config('keystone.pool', 12))
                ->values()
                ->all();
        });

        if ($unlocked) {
            return $rows;
        }

        return array_map(fn (array $row): array => $this->lock($row), $rows);
    }

    /**
     * Strips everything that would leak a Pro market's call.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function lock(array $row): array
    {
        return [
            ...$row,
            'outcome_label' => null,
            'probability' => null,
            'score' => null,
            'confidence' => null,
            'risk_notes' => [],
            'locked' => true,
            'can_add' => false,
        ];
    }

    /**
     * Score a candidate: model probability minus the risks that turn a
     * comfortable over into a 0–0.
     *
     * @return array<string, mixed>
     */
    private function scorePick(Prediction $prediction): array
    {
        $fixture = $prediction->fixture;
        $probability = (float) $prediction->probability;
        $penalties = [];
        $score = $probability;

        $homeForm = $fixture?->homeTeam?->form ?? collect();
        $awayForm = $fixture?->awayTeam?->form ?? collect();

        // Both sides recently failing to score is the strongest 0–0 signal.
        $homeBlanks = $this->goallessCount($homeForm);
        $awayBlanks = $this->goallessCount($awayForm);

        if ($homeBlanks >= 2 && $awayBlanks >= 2) {
            $score -= 6;
            $penalties[] = 'Both teams blanked twice in their last six.';
        } elseif ($homeBlanks >= 3 || $awayBlanks >= 3) {
            $score -= 3;
            $penalties[] = 'One side has failed to score in three of six.';
        }

        // "Playable" is not a nice-to-have: Bet9ja publishes only the Under
        // side on the biggest favourites, so an Over 0.5 pick there can never
        // become a booking code. When we hold odds for the fixture, require
        // this exact line to be priced; without odds data we cannot tell, so it
        // only costs a point.
        // Match the odds payload key: over_0_5 / over_1_5 (and the under side).
        $line = $prediction->market?->code === 'over_under_1_5' ? '1.5' : '0.5';
        $side = str_contains(strtolower((string) $prediction->outcome_code), 'under') ? 'under' : 'over';
        $lineKey = $side.'_'.str_replace('.', '_', $line);

        [$bookmakers, $checked] = $this->bookmakersFor($fixture, $lineKey);
        $listed = $bookmakers !== [];
        $required = (int) config('keystone.min_bookmakers', 2);

        if ($checked > 0) {
            // A line the bookmakers hide cannot be played, so it is not a
            // Keystone. Majority coverage keeps one feed outage from emptying
            // the board while never publishing a single-bookmaker call.
            if (count($bookmakers) < min($required, $checked)) {
                $score = 0;
            }
        } else {
            // No verification data at all: rank it, but lower.
            $score -= 1;
        }

        // Thin form data is a coverage gap rather than a 0-0 signal, so it
        // only nudges the ranking instead of disqualifying a leg. Excluding
        // these left whole leagues off the same-day board.
        if ($homeForm->count() < 3 || $awayForm->count() < 3) {
            $score -= 1;
            $penalties[] = 'Limited recent form for one side.';
        }

        return [
            'prediction_id' => $prediction->id,
            'fixture_id' => $prediction->fixture_id,
            'fixture_label' => $fixture?->fixtureLabel(),
            'home_team' => $fixture?->homeTeam?->name,
            'away_team' => $fixture?->awayTeam?->name,
            'league_name' => $fixture?->league?->name,
            'kickoff_at' => $fixture?->kickoff_at?->toIso8601String(),
            'market_code' => $prediction->market?->code,
            'market_name' => $prediction->market?->name,
            'outcome_code' => $prediction->outcome_code,
            'outcome_label' => $prediction->outcome_label,
            'probability' => round($probability, 1),
            'score' => round(max(0, min(100, $score)), 1),
            'confidence' => $prediction->confidence?->value,
            'bookmaker_listed' => $listed,
            'bookmakers' => $bookmakers,
            'bookmakers_checked' => $checked,
            'risk_notes' => $penalties,
            'locked' => false,
            'can_add' => (bool) $fixture?->isPredictionOpen(),
        ];
    }

    /**
     * Two feeds can carry the same match under slightly different names. A
     * board that lists Porto twice is a bug, and both legs would collide in
     * the slip anyway.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function withoutDuplicateFixtures(Collection $rows): Collection
    {
        $kept = collect();

        foreach ($rows as $row) {
            $duplicate = $kept->contains(fn (array $candidate): bool => $this->isSameFixture($candidate, $row));

            if (! $duplicate) {
                $kept->push($row);
            }
        }

        return $kept;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function isSameFixture(array $a, array $b): bool
    {
        $kickoffA = Carbon::parse($a['kickoff_at']);
        $kickoffB = Carbon::parse($b['kickoff_at']);

        if ($kickoffA->diffInMinutes($kickoffB) > 60) {
            return false;
        }

        $homeMatches = TeamNameMatcher::matches((string) $a['home_team'], (string) $b['home_team']);
        $awayMatches = TeamNameMatcher::matches((string) $a['away_team'], (string) $b['away_team']);

        return $homeMatches && $awayMatches;
    }

    /**
     * Which of the three bookmakers price this exact line.
     *
     * @return array{0: array<int, string>, 1: int} offering bookmakers and how
     *                                              many were checked
     */
    private function bookmakersFor(?Fixture $fixture, string $lineKey): array
    {
        $payload = $fixture?->external_payload ?? [];
        $map = data_get($payload, 'odds_bookmakers');

        if (is_array($map) && $map !== []) {
            $offering = [];

            foreach ($map as $slug => $lines) {
                if (is_array($lines) && is_numeric($lines[$lineKey] ?? null)) {
                    $offering[] = (string) $slug;
                }
            }

            return [$offering, count($map)];
        }

        // Older payloads only carry the Bet9ja snapshot.
        $odds = data_get($payload, 'odds');

        if (is_array($odds) && $odds !== []) {
            return is_numeric($odds[$lineKey] ?? null) ? [['bet9ja'], 1] : [[], 1];
        }

        return [[], 0];
    }

    /**
     * @param  Collection<int, mixed>  $form
     */
    private function goallessCount(Collection $form): int
    {
        return $form
            ->filter(fn ($entry): bool => (int) ($entry->goals_for ?? 0) === 0)
            ->count();
    }

    /**
     * @param  array<int, array<string, mixed>>  $picks
     * @return array<string, mixed>
     */
    private function ticket(string $key, string $label, array $picks, int $size): array
    {
        $legs = array_slice($picks, 0, $size);
        $available = count($legs) === $size;
        $locked = collect($legs)->contains(fn (array $leg): bool => (bool) $leg['locked']);
        $combined = $available && ! $locked
            ? array_reduce(
                $legs,
                fn (float $carry, array $leg): float => $carry * ($leg['probability'] / 100),
                1.0,
            )
            : null;

        return [
            'key' => $key,
            'label' => $label,
            'size' => $size,
            'available' => $available,
            'locked' => $locked,
            'combined_probability' => $combined !== null ? round($combined * 100, 1) : null,
            'legs' => $legs,
        ];
    }

    /**
     * Settled record for the markets Keystone draws from, so the board can
     * publish what actually happened instead of only model output.
     *
     * @return array<string, mixed>
     */
    private function record(): array
    {
        /** @var array<string, mixed> $record */
        $record = Cache::remember('keystone:record', now()->addMinutes(30), function (): array {
            $settled = PredictionHistory::query()
                ->where('is_backtest', false)
                ->whereIn('market_name', ['Total Goals 0.5', 'Total Goals 1.5'])
                ->whereIn('status', ['won', 'lost'])
                ->where('probability', '>=', (int) config('keystone.min_probability', 85));

            $totals = $settled->toBase()->selectRaw(
                "sum(case when status = 'won' then 1 else 0 end) as wins, count(*) as settled",
            )->first();

            $wins = (int) ($totals->wins ?? 0);
            $count = (int) ($totals->settled ?? 0);

            return [
                'settled' => $count,
                'wins' => $wins,
                'hit_rate' => $count > 0 ? round(($wins / $count) * 100, 1) : null,
                'window' => 'All settled model calls at 85% or higher',
            ];
        });

        return $record;
    }

    /**
     * Kept public for the settlement backfill: the earliest kick-off on the
     * board tells the desk when the first result is due.
     */
    public function firstKickoff(?User $user): ?Carbon
    {
        $picks = $this->picks($user);

        return isset($picks[0]['kickoff_at']) ? Carbon::parse($picks[0]['kickoff_at']) : null;
    }
}
