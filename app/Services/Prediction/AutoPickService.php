<?php

namespace App\Services\Prediction;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Bookmakers\BookmakerManager;
use App\Support\SportCatalog;
use App\Support\SportFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds a slip automatically for a target total odds and match day.
 *
 * At most one prediction is chosen per fixture, but every eligible
 * recommended call on that fixture is considered so a higher-odds market can
 * be used when the target needs it. A bounded search finds the combination
 * whose combined odds land closest to the requested target without exceeding
 * the member's plan selection limit.
 *
 * Bookmaker odds are used when the feed has them; otherwise the model's fair
 * odds (100 / probability) stand in so the feature still works for fixtures
 * without a published price. The controller/UI labels this clearly.
 */
class AutoPickService
{
    /** Preset match-day filters supported by the auto-pick builder. */
    public const DATE_FILTERS = ['today', 'tomorrow', 'weekend'];

    public function __construct(
        private readonly PlanAccessService $access,
        private readonly BookmakerManager $bookmakers,
    ) {}

    /**
     * @return array{
     *     date: string,
     *     date_label: string,
     *     target_odds: float,
     *     combined_odds: ?float,
     *     combined_probability: ?float,
     *     reached: bool,
     *     max_selections: int,
     *     selections: Collection<int, array{
     *         prediction: Prediction,
     *         fixture: Fixture,
     *         odds: float,
     *         probability: float,
     *         odds_source: string
     *     }>,
     *     message: string
     * }
     */
    public function pick(?User $user, string $dateFilter, float $targetOdds): array
    {
        [$from, $to] = $this->dateRange($dateFilter);
        $label = $this->dateLabel($dateFilter);
        $maxSelections = max(1, $this->access->maxBuilderSelections($user));
        $groups = $this->candidates($user, $from, $to);

        $options = [];
        $optionGroups = [];

        foreach ($groups as $group) {
            $indices = [];

            foreach ($group['options'] as $option) {
                $options[] = $option + ['fixture' => $group['fixture']];
                $indices[] = count($options) - 1;
            }

            $optionGroups[] = $indices;
        }

        $chosen = $this->choose($options, $optionGroups, $maxSelections, $targetOdds);
        $reached = $chosen !== null && $chosen['reached'];

        if ($chosen === null) {
            return [
                'date' => $dateFilter,
                'date_label' => $label,
                'target_odds' => $targetOdds,
                'combined_odds' => null,
                'combined_probability' => null,
                'reached' => false,
                'max_selections' => $maxSelections,
                'selections' => collect(),
                'message' => 'No open recommended picks were found for '.$label.'. Try another date.',
            ];
        }

        $selections = collect($chosen['ids'])
            ->map(fn (int $index): array => $options[$index])
            ->sortBy(fn (array $candidate): int => $candidate['fixture']->kickoff_at?->timestamp ?? 0)
            ->values();

        $combinedOdds = round($selections->reduce(
            fn (float $carry, array $candidate): float => $carry * $candidate['odds'],
            1.0,
        ), 2);

        $combinedProbability = round($selections->reduce(
            fn (float $carry, array $candidate): float => $carry * $candidate['probability'],
            1.0,
        ) * 100, 2);

        $count = $selections->count();
        $targetLabel = number_format($targetOdds, 2);
        $oddsLabel = number_format($combinedOdds, 2);

        $message = $reached
            ? "Auto-picked {$count} ".($count === 1 ? 'selection' : 'selections')." for {$label} — combined odds {$oddsLabel} to match your {$targetLabel} target. Review and remove any pick before creating a slip."
            : "Auto-picked {$count} ".($count === 1 ? 'selection' : 'selections')." for {$label}, but combined odds only reach {$oddsLabel} against your {$targetLabel} target. Try another date or adjust the target.";

        return [
            'date' => $dateFilter,
            'date_label' => $label,
            'target_odds' => $targetOdds,
            'combined_odds' => $combinedOdds,
            'combined_probability' => $combinedProbability,
            'reached' => $reached,
            'max_selections' => $maxSelections,
            'selections' => $selections,
            'message' => $message,
        ];
    }

    /**
     * @return Collection<int, array{
     *     fixture: Fixture,
     *     options: array<int, array{
     *         prediction: Prediction,
     *         odds: float,
     *         probability: float,
     *         odds_source: string
     *     }>
     * }>
     */
    private function candidates(?User $user, Carbon $from, Carbon $to): Collection
    {
        $feedBase = fn (): Builder => Fixture::query()
            ->where('status', FixtureStatus::Scheduled->value)
            ->where('kickoff_at', '>', Fixture::predictionCutoff())
            ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData());

        $realSports = SportFeed::realSports($feedBase());
        $demoSports = array_values(array_diff(SportCatalog::keys(), $realSports));

        $fixtures = SportFeed::constrain(
            $feedBase()
                ->whereBetween('kickoff_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                ->with([
                    'league',
                    'homeTeam',
                    'awayTeam',
                    'recommendedPredictions.market',
                ])
                ->orderBy('kickoff_at'),
            $realSports,
            $demoSports,
        )->get();

        $hasEnabledBookmakers = $this->bookmakers->enabled()->isNotEmpty();
        $groups = collect();

        foreach ($fixtures as $fixture) {
            if (! $fixture->isPredictionOpen()) {
                continue;
            }

            $optionsByOdds = [];

            $predictions = $fixture->recommendedPredictions
                ->filter(function (Prediction $prediction) use ($fixture, $user, $hasEnabledBookmakers): bool {
                    if ($prediction->isLocked()) {
                        return false;
                    }

                    $market = $prediction->market;

                    if (! $market || ! $market->is_active) {
                        return false;
                    }

                    if (! $this->access->canAccessMarket((string) $market->code, $user)) {
                        return false;
                    }

                    if ($hasEnabledBookmakers
                        && ! $this->bookmakers->supportsDirectSelection(
                            $fixture,
                            (string) $market->code,
                            $prediction->outcome_code,
                            $prediction->line,
                        )) {
                        return false;
                    }

                    return (float) $prediction->probability > 0;
                })
                ->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability);

            foreach ($predictions as $prediction) {
                $probability = (float) $prediction->probability / 100;

                if ($probability <= 0) {
                    continue;
                }

                $bookmakerOdds = $prediction->odds !== null && (float) $prediction->odds > 1.0
                    ? (float) $prediction->odds
                    : null;

                $odds = $bookmakerOdds ?? round(1 / $probability, 3);

                if ($odds <= 1.0) {
                    continue;
                }

                $oddsCents = (int) round($odds * 100);

                if (isset($optionsByOdds[$oddsCents])) {
                    continue;
                }

                $prediction->setRelation('fixture', $fixture);

                $optionsByOdds[$oddsCents] = [
                    'prediction' => $prediction,
                    'odds' => $odds,
                    'probability' => $probability,
                    'odds_source' => $bookmakerOdds !== null ? 'bookmaker' : 'model',
                ];
            }

            if ($optionsByOdds === []) {
                continue;
            }

            krsort($optionsByOdds);

            $groups->push([
                'fixture' => $fixture,
                'options' => array_values($optionsByOdds),
            ]);
        }

        return $groups;
    }

    /**
     * Search over capped product buckets, allowing at most one option per
     * fixture group, to find the combination whose combined odds are closest
     * to the target from above. If the target cannot be reached with the plan
     * limit, the largest achievable combination is returned and marked short.
     *
     * @param  array<int, array{prediction: Prediction, fixture: Fixture, odds: float, probability: float, odds_source: string}>  $options
     * @param  array<int, array<int, int>>  $optionGroups
     * @return array{ids: array<int, int>, reached: bool}|null
     */
    private function choose(array $options, array $optionGroups, int $maxSelections, float $targetOdds): ?array
    {
        if ($options === []) {
            return null;
        }

        $targetCents = (int) round($targetOdds * 100);

        /** @var array<int, array{product: float, cents: int, probability: float, count: int, ids: array<int, int>}> $states */
        $states = [
            100 => [
                'product' => 1.0,
                'cents' => 100,
                'probability' => 1.0,
                'count' => 0,
                'ids' => [],
            ],
        ];

        /** @var array{product: float, cents: int, probability: float, count: int, ids: array<int, int>}|null $bestAbove */
        $bestAbove = null;

        foreach ($optionGroups as $indices) {
            $next = $states;

            foreach ($states as $state) {
                if ($state['count'] >= $maxSelections) {
                    continue;
                }

                foreach ($indices as $optionIndex) {
                    $candidate = $options[$optionIndex];

                    $newProduct = $state['product'] * $candidate['odds'];
                    $newProbability = $state['probability'] * $candidate['probability'];
                    $newCount = $state['count'] + 1;
                    $newCents = (int) round($newProduct * 100);
                    $newIds = $state['ids'];
                    $newIds[] = $optionIndex;

                    if ($newCents >= $targetCents) {
                        if ($this->isBetterAbove($bestAbove, $newCents, $newCount, $newProbability, $targetCents)) {
                            $bestAbove = [
                                'product' => $newProduct,
                                'cents' => $newCents,
                                'probability' => $newProbability,
                                'count' => $newCount,
                                'ids' => $newIds,
                            ];
                        }

                        continue;
                    }

                    $existing = $next[$newCents] ?? null;

                    if ($existing === null
                        || $newCount < $existing['count']
                        || ($newCount === $existing['count'] && $newProbability > $existing['probability'])) {
                        $next[$newCents] = [
                            'product' => $newProduct,
                            'cents' => $newCents,
                            'probability' => $newProbability,
                            'count' => $newCount,
                            'ids' => $newIds,
                        ];
                    }
                }
            }

            $states = $next;
        }

        if ($bestAbove !== null) {
            return ['ids' => $bestAbove['ids'], 'reached' => true];
        }

        $bestBelow = null;

        foreach ($states as $state) {
            if ($state['count'] === 0) {
                continue;
            }

            if ($bestBelow === null
                || $state['product'] > $bestBelow['product']
                || ($state['product'] === $bestBelow['product'] && $state['count'] < $bestBelow['count'])) {
                $bestBelow = $state;
            }
        }

        if ($bestBelow === null) {
            return null;
        }

        return ['ids' => $bestBelow['ids'], 'reached' => false];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function dateRange(string $dateFilter): array
    {
        $now = now();

        return match ($dateFilter) {
            'tomorrow' => [
                $now->copy()->addDay()->startOfDay(),
                $now->copy()->addDay()->endOfDay(),
            ],
            'weekend' => $this->weekendRange($now),
            default => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
            ],
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function weekendRange(Carbon $now): array
    {
        if ($now->isSaturday()) {
            return [
                $now->copy()->startOfDay(),
                $now->copy()->addDay()->endOfDay(),
            ];
        }

        if ($now->isSunday()) {
            return [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
            ];
        }

        $saturday = $now->copy()->next(Carbon::SATURDAY)->startOfDay();

        return [$saturday, $saturday->copy()->addDay()->endOfDay()];
    }

    private function dateLabel(string $dateFilter): string
    {
        return match ($dateFilter) {
            'tomorrow' => 'tomorrow',
            'weekend' => 'this weekend',
            default => 'today',
        };
    }

    /**
     * Prefer combinations that land close to the target without turning a
     * 5-odds slip into a nine-leg accumulator. Each extra selection carries a
     * small penalty so a slightly higher product with fewer legs wins.
     *
     * @param  array{product: float, cents: int, probability: float, count: int, ids: array<int, int>}|null  $best
     */
    private function isBetterAbove(
        ?array $best,
        int $cents,
        int $count,
        float $probability,
        int $targetCents,
    ): bool {
        if ($best === null) {
            return true;
        }

        $newScore = $this->aboveScore($cents, $count, $targetCents);
        $bestScore = $this->aboveScore($best['cents'], $best['count'], $targetCents);

        if (abs($newScore - $bestScore) > 0.0001) {
            return $newScore < $bestScore;
        }

        if ($cents !== $best['cents']) {
            return $cents < $best['cents'];
        }

        if ($count !== $best['count']) {
            return $count < $best['count'];
        }

        return $probability > $best['probability'];
    }

    private function aboveScore(int $cents, int $count, int $targetCents): float
    {
        $overshootPercent = (($cents - $targetCents) / max(1, $targetCents)) * 100;

        return $overshootPercent + ($count * 4.0);
    }
}
