<?php

namespace App\Services\Prediction;

/**
 * Resolves bookmaker prices for a model market/outcome from whatever odds
 * snapshots the fixture carries. Sync stores a primary flat/structured snapshot
 * in `odds` and each bookmaker's answer in `odds_bookmakers`; the best price
 * available across them is the one used for value-edge scoring.
 */
class MarketOddsResolver
{
    /**
     * Best available price for each requested outcome, keyed by outcome code.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, string>  $outcomeCodes
     * @return array<string, array{odds: float, source: string}>
     */
    public function pricesFor(array $payload, string $marketCode, array $outcomeCodes): array
    {
        $prices = [];

        foreach ($this->sources($payload) as [$source, $odds]) {
            foreach ($outcomeCodes as $outcomeCode) {
                $price = $this->priceFrom($odds, $marketCode, (string) $outcomeCode);

                if ($price === null) {
                    continue;
                }

                $existing = $prices[(string) $outcomeCode]['odds'] ?? 0.0;

                if ($price > $existing) {
                    $prices[(string) $outcomeCode] = [
                        'odds' => $price,
                        'source' => $source,
                    ];
                }
            }
        }

        return $prices;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{0: string, 1: array<string, mixed>}>
     */
    private function sources(array $payload): array
    {
        $sources = [];

        if (is_array($payload['consensus_odds'] ?? null)) {
            $sources[] = ['consensus', $payload['consensus_odds']];
        }

        if (is_array($payload['odds'] ?? null)) {
            $source = (string) ($payload['odds']['source'] ?? $payload['odds_source'] ?? 'odds');
            $sources[] = [$source, $payload['odds']];
        }

        if (is_array($payload['odds_bookmakers'] ?? null)) {
            foreach ($payload['odds_bookmakers'] as $slug => $odds) {
                if (! is_array($odds)) {
                    continue;
                }

                $source = (string) ($odds['source'] ?? $slug);
                $sources[] = [$source, $odds];
            }
        }

        if (is_array($payload['basketball_odds'] ?? null)) {
            foreach ($payload['basketball_odds'] as $slug => $odds) {
                if (! is_array($odds)) {
                    continue;
                }

                $markets = array_filter([
                    'point_spread' => is_array($odds['point_spread_odds'] ?? null) ? $odds['point_spread_odds'] : null,
                    'total_points' => is_array($odds['total_points_odds'] ?? null) ? $odds['total_points_odds'] : null,
                    'team_points' => is_array($odds['home_team_points_odds'] ?? null) ? $odds['home_team_points_odds'] : null,
                    'total_free_throws' => is_array($odds['free_throws_odds'] ?? null) ? $odds['free_throws_odds'] : null,
                ]);

                if ($markets !== []) {
                    $sources[] = ['basketball:'.$slug, ['markets' => $markets]];
                }
            }
        }

        return $sources;
    }

    /**
     * @param  array<string, mixed>  $odds
     */
    private function priceFrom(array $odds, string $marketCode, string $outcomeCode): ?float
    {
        $structured = $odds['markets'][$marketCode][$outcomeCode] ?? null;

        if ($this->validOdd($structured)) {
            return (float) $structured;
        }

        // Some feeds group prices by market code without the `markets` wrapper.
        $grouped = is_array($odds[$marketCode] ?? null) ? ($odds[$marketCode][$outcomeCode] ?? null) : null;

        if ($this->validOdd($grouped)) {
            return (float) $grouped;
        }

        // Older snapshots only carry flat 1X2 and goal-line keys.
        if ($this->usesFlatLegacyKey($marketCode)) {
            $legacy = $odds[$outcomeCode] ?? null;

            if ($this->validOdd($legacy)) {
                return (float) $legacy;
            }
        }

        return null;
    }

    private function usesFlatLegacyKey(string $marketCode): bool
    {
        return $marketCode === 'match_result'
            || str_starts_with($marketCode, 'over_under_')
            || $marketCode === 'ht_over_under_1_5';
    }

    private function validOdd(mixed $value): bool
    {
        return is_numeric($value) && (float) $value > 1.0;
    }
}
