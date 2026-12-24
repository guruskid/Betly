<?php

namespace App\Services\Bookmakers;

use App\Models\Fixture;

/**
 * Which bookmakers price a specific goal line.
 *
 * The odds sync stores each bookmaker's answer per fixture. A line missing at
 * one book can be priced at another — Bet9ja hides Over 0.5 on Macará vs Aucas
 * while BetKing and SportyBet publish it — so the app should route the user to
 * a book that can actually take the bet instead of failing at creation.
 */
final class MarketAvailability
{
    /** Bookmakers the sync verifies, in display order. */
    public const BOOKMAKERS = ['bet9ja', 'betking', 'sportybet'];

    /** Human labels for messages. */
    public const LABELS = [
        'bet9ja' => 'Bet9ja',
        'betking' => 'BetKing',
        'sportybet' => 'SportyBet',
    ];

    /**
     * Odds payload key for a selection, e.g. over_under_0_5 / over_0_5 → over_0_5.
     * Returns null for markets that are not goal lines.
     */
    public static function lineKey(string $marketCode, ?string $outcomeCode): ?string
    {
        if (! preg_match('/^over_under_(\d+)_(\d+)$/', $marketCode, $matches)) {
            return null;
        }

        $line = $matches[1].'.'.$matches[2];
        $side = str_contains(strtolower((string) $outcomeCode), 'under') ? 'under' : 'over';

        return $side.'_'.str_replace('.', '_', $line);
    }

    /**
     * Bookmakers that price this line, plus how many were checked.
     *
     * @return array{0: array<int, string>, 1: int}|null null when the fixture
     *                                                   has no market data
     */
    public static function bookmakersFor(Fixture $fixture, string $lineKey): ?array
    {
        $payload = $fixture->external_payload ?? [];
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

        return null;
    }

    /**
     * Bookmakers that price a selection, or null when unknown.
     *
     * @return array<int, string>|null
     */
    public static function bookmakersForSelection(Fixture $fixture, string $marketCode, ?string $outcomeCode): ?array
    {
        $lineKey = self::lineKey($marketCode, $outcomeCode);

        if ($lineKey === null) {
            return null;
        }

        [$offering] = self::bookmakersFor($fixture, $lineKey) ?? [null];

        return $offering;
    }

    /**
     * Does this bookmaker price this exact selection?
     *
     * Returns null when it cannot be known (no sync data, or a market the
     * payload does not cover) so callers never disable a book by accident.
     */
    public static function supportsSelection(Fixture $fixture, string $slug, string $marketCode, ?string $outcomeCode, ?float $line = null): ?bool
    {
        if (in_array($marketCode, ['point_spread', 'total_points', 'team_points', 'total_free_throws'], true)) {
            $basketball = data_get($fixture->external_payload ?? [], 'basketball_odds.'.$slug);

            if (! is_array($basketball)) {
                return null;
            }

            $lineField = match ($marketCode) {
                'point_spread' => 'point_spread_line',
                'total_points' => 'points_total_line',
                'team_points' => 'home_team_points_line',
                'total_free_throws' => 'free_throws_total_line',
            };
            $offered = $basketball[$lineField] ?? null;

            if (! is_numeric($offered)) {
                return $marketCode === 'total_free_throws' ? null : false;
            }

            return $line === null || abs((float) $offered - $line) < 0.001;
        }

        $map = data_get($fixture->external_payload ?? [], 'odds_bookmakers');

        if (! is_array($map) || $map === []) {
            return null;
        }

        $lineKey = self::lineKey($marketCode, $outcomeCode);

        if ($lineKey === null) {
            return null;
        }

        if (! array_key_exists($slug, $map)) {
            return false;
        }

        return is_numeric($map[$slug][$lineKey] ?? null);
    }

    /**
     * A sentence naming books that do price the line, for error messages.
     *
     * @param  array<int, string>  $options
     */
    public static function alternatives(array $options): string
    {
        $names = array_values(array_map(
            fn (string $slug): string => self::LABELS[$slug] ?? ucfirst($slug),
            $options,
        ));

        if ($names === []) {
            return '';
        }

        $last = array_pop($names);

        return $names === []
            ? $last.' does list it'
            : implode(', ', $names).' and '.$last.' do list it';
    }
}
