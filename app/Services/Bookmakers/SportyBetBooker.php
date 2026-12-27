<?php

namespace App\Services\Bookmakers;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Models\Fixture;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates real SportyBet booking codes.
 *
 * SportyBet's betslip "Book Bet" button calls its own public share endpoint as
 * a guest and returns a share code that can be loaded on SportyBet. No account
 * or partner key is involved. Every code is read back through the public share
 * endpoint before it is shown, so Betly never presents a code SportyBet cannot
 * resolve.
 *
 * Market availability is validated by SportyBet when the coupon is shared and
 * again when the returned code is read back. Betly therefore only loads the
 * lightweight fixture feed here; fetching the full market list for every leg
 * trips SportyBet's rate limiter on large slips.
 */
class SportyBetBooker
{
    private const SHARE = 'https://www.sportybet.com/api/ng/orders/share';

    private const FEED = 'https://www.sportybet.com/api/ng/factsCenter/pcUpcomingEvents';

    private const EVENT = 'https://www.sportybet.com/api/ng/factsCenter/event';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    /**
     * The listing endpoint only needs one market per event to discover the
     * fixture.
     */
    private const SCAN_MARKET_IDS = '1';

    /**
     * Pages fetched per parallel batch. SportyBet rate limits bursts, so a
     * cold feed is loaded a few pages at a time instead of all at once.
     */
    private const FEED_BATCH_SIZE = 4;

    /**
     * Our market code → SportyBet market id, goal line, and outcome ids.
     *
     * @var array<string, array{market: string, line: ?float, outcomes: array<string, string>}>
     */
    private const MARKETS = [
        'match_result' => ['market' => '1', 'line' => null, 'outcomes' => ['home' => '1', 'draw' => '2', 'away' => '3']],
        'double_chance' => ['market' => '10', 'line' => null, 'outcomes' => [
            'home_or_draw' => '9', 'home_or_away' => '10', 'draw_or_away' => '11',
        ]],
        'draw_no_bet' => ['market' => '11', 'line' => null, 'outcomes' => ['home_dnb' => '4', 'away_dnb' => '5']],
        'btts' => ['market' => '29', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'over_under_0_5' => ['market' => '18', 'line' => 0.5, 'outcomes' => ['over_0_5' => '12', 'under_0_5' => '13']],
        'over_under_1_5' => ['market' => '18', 'line' => 1.5, 'outcomes' => ['over_1_5' => '12', 'under_1_5' => '13']],
        'over_under_2_5' => ['market' => '18', 'line' => 2.5, 'outcomes' => ['over_2_5' => '12', 'under_2_5' => '13']],
        'over_under_3_5' => ['market' => '18', 'line' => 3.5, 'outcomes' => ['over_3_5' => '12', 'under_3_5' => '13']],
        'over_under_4_5' => ['market' => '18', 'line' => 4.5, 'outcomes' => ['over_4_5' => '12', 'under_4_5' => '13']],
        'over_under_5_5' => ['market' => '18', 'line' => 5.5, 'outcomes' => ['over_5_5' => '12', 'under_5_5' => '13']],
        'ht_result' => ['market' => '60', 'line' => null, 'outcomes' => ['home' => '1', 'draw' => '2', 'away' => '3']],
        'second_half_result' => ['market' => '83', 'line' => null, 'outcomes' => ['home' => '1', 'draw' => '2', 'away' => '3']],
        'ht_double_chance' => ['market' => '63', 'line' => null, 'outcomes' => [
            'home_or_draw' => '9', 'home_or_away' => '10', 'draw_or_away' => '11',
        ]],
        'second_half_double_chance' => ['market' => '85', 'line' => null, 'outcomes' => [
            'home_or_draw' => '9', 'home_or_away' => '10', 'draw_or_away' => '11',
        ]],
        'ht_over_under_0_5' => ['market' => '68', 'line' => 0.5, 'outcomes' => ['over_0_5' => '12', 'under_0_5' => '13']],
        'ht_over_under_1_5' => ['market' => '68', 'line' => 1.5, 'outcomes' => ['over_1_5' => '12', 'under_1_5' => '13']],
        'ht_over_under_2_5' => ['market' => '68', 'line' => 2.5, 'outcomes' => ['over_2_5' => '12', 'under_2_5' => '13']],
        'home_clean_sheet' => ['market' => '31', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'home_win_either_half' => ['market' => '50', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'away_win_either_half' => ['market' => '51', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'both_halves_under_1_5' => ['market' => '59', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'home_win_to_nil' => ['market' => '33', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'away_win_to_nil' => ['market' => '34', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'draw_or_btts' => ['market' => '900041', 'line' => null, 'outcomes' => ['yes' => '39', 'no' => '40']],
        'highest_scoring_half' => ['market' => '52', 'line' => null, 'outcomes' => [
            'first_half' => '436', 'second_half' => '438', 'tie' => '440',
        ]],
        'home_lead_by_one' => ['market' => '60303', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'away_lead_by_one' => ['market' => '60306', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'home_team_streak_3' => ['market' => '60021', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'away_team_streak_3' => ['market' => '60022', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        'any_team_streak_3' => ['market' => '60020', 'line' => null, 'outcomes' => ['yes' => '74', 'no' => '76']],
        // Basketball lines are dynamic: legFor() builds the specifier from
        // the stored prediction line. Market ids: 223 handicap, 225 total,
        // 227 home team total.
        'point_spread' => ['market' => '223', 'line' => null, 'outcomes' => ['home' => '1714', 'away' => '1715']],
        'total_points' => ['market' => '225', 'line' => null, 'outcomes' => ['over' => '12', 'under' => '13']],
        'team_points' => ['market' => '227', 'line' => null, 'outcomes' => ['over' => '12', 'under' => '13']],
        'total_free_throws' => ['market' => '900974', 'line' => null, 'outcomes' => ['over' => '12', 'under' => '13']],
        'first_game_total_points' => ['market' => '247', 'line' => null, 'outcomes' => ['over' => '12', 'under' => '13']],
    ];

    /**
     * Fallback when a selection is no longer linked to a prediction.
     *
     * @var array<string, string>
     */
    private const MARKET_NAMES = [
        'Match Result' => 'match_result',
        'Double Chance' => 'double_chance',
        'Draw No Bet' => 'draw_no_bet',
        'Both Teams To Score' => 'btts',
        'Total Goals 0.5' => 'over_under_0_5',
        'Total Goals 1.5' => 'over_under_1_5',
        'Total Goals 2.5' => 'over_under_2_5',
        'Total Goals 3.5' => 'over_under_3_5',
        'Total Goals 4.5' => 'over_under_4_5',
        'Total Goals 5.5' => 'over_under_5_5',
        'Half-time Result' => 'ht_result',
        '2nd Half Result' => 'second_half_result',
        'Half-time Goals 0.5' => 'ht_over_under_0_5',
        'Half-time Goals 1.5' => 'ht_over_under_1_5',
        'Half-time Goals 2.5' => 'ht_over_under_2_5',
        '1st Half - Double Chance' => 'ht_double_chance',
        '2nd Half - Double Chance' => 'second_half_double_chance',
        'Home Team Clean Sheet' => 'home_clean_sheet',
        'Home Team to Win Either Half' => 'home_win_either_half',
        'Away Team to Win Either Half' => 'away_win_either_half',
        'Both Halves Under 1.5' => 'both_halves_under_1_5',
        'Home Team to Win to Nil' => 'home_win_to_nil',
        'Away Team to Win to Nil' => 'away_win_to_nil',
        'Draw or GG' => 'draw_or_btts',
        'Highest Scoring Half' => 'highest_scoring_half',
        'Home Team To Lead By 1 Goal At Any Time' => 'home_lead_by_one',
        'Away Team To Lead By 1 Goal At Any Time' => 'away_lead_by_one',
        'Home Team To Score 3 or More Goals in a Row' => 'home_team_streak_3',
        'Away Team To Score 3 or More Goals in a Row' => 'away_team_streak_3',
        'Any Team To Score 3 or More Goals in a Row' => 'any_team_streak_3',
        'Point Spread' => 'point_spread',
        'Total Points' => 'total_points',
        'Team Points' => 'team_points',
        'Total Free Throws' => 'total_free_throws',
        'Total Free Throws Scored' => 'total_free_throws',
        'Winner' => 'match_result',
        'Point Handicap' => 'point_spread',
        '1st game - total points' => 'first_game_total_points',
        '1st Game Total Points' => 'first_game_total_points',
    ];

    public function book(BettingSlip $slip): BookingResult
    {
        $slip->loadMissing(['selections.prediction.market', 'selections.fixture']);

        if ($slip->selections->isEmpty()) {
            return BookingResult::failed('This slip has no selections.');
        }

        $unsupported = $slip->selections->reject(
            fn (BettingSlipSelection $selection): bool => isset(self::MARKETS[$this->marketCode($selection) ?? '']),
        );

        if ($unsupported->isNotEmpty()) {
            $markets = $unsupported
                ->map(fn (BettingSlipSelection $selection): string => $selection->market_name)
                ->unique()
                ->values();
            $marketCodes = $unsupported
                ->map(fn (BettingSlipSelection $selection): ?string => $this->marketCode($selection))
                ->filter()
                ->unique()
                ->values();

            $alternatives = [];

            foreach (['bet9ja', 'betking'] as $slug) {
                $supported = match ($slug) {
                    'bet9ja' => app(Bet9jaBooker::class)->supportedMarketCodes(),
                    'betking' => app(BetKingBooker::class)->supportedMarketCodes(),
                };
                $label = $slug === 'bet9ja' ? 'Bet9ja' : 'BetKing';

                if ($marketCodes->every(fn (string $code): bool => in_array($code, $supported, true))) {
                    $alternatives[] = $label;
                }
            }

            $alternativeText = $alternatives !== []
                ? 'Create this slip with '.implode(' or ', $alternatives).' instead, or remove '
                : 'No enabled bookmaker offers that market — remove ';

            return BookingResult::failed(
                'SportyBet does not list '.$this->listWords($markets->all()).' — its coupons have no market there. '
                .$alternativeText.($markets->count() === 1 ? 'that market' : 'those markets').'. Nothing was created.',
                [],
                ['unsupported_markets' => $markets->all()],
            );
        }

        try {
            // One feed load per sport covers every leg, even when the slip
            // spans days or mixes tennis with football.
            $hours = $this->hoursAhead($slip);
            $feeds = [];
            $events = [];

            foreach ($slip->selections as $selection) {
                $sport = strtolower((string) ($selection->fixture?->sport ?: 'football'));
                $feeds[$sport] ??= $this->events($hours, $sport);
                $event = $this->matchEvent(
                    $feeds[$sport],
                    (string) $selection->home_team_name,
                    (string) $selection->away_team_name,
                    $selection->kickoff_at,
                );

                if (! $event) {
                    return BookingResult::failed(
                        'SportyBet does not currently list '.$selection->home_team_name.' vs '.$selection->away_team_name.' ('.$selection->outcome_label.'). '
                        .'SportyBet lists fixtures a few weeks ahead, so try again closer to kick-off. Nothing was created.',
                    );
                }

                $events[$selection->id] = $event;
            }

            $legs = [];

            foreach ($slip->selections as $selection) {
                $leg = $this->legFor($selection, $events[$selection->id] ?? null);

                if (! $leg) {
                    return BookingResult::failed(
                        'SportyBet is not offering '.$selection->outcome_label.' for '.$selection->home_team_name.' vs '.$selection->away_team_name.'. '
                        .'Nothing was created.',
                    );
                }

                $legs[] = $leg;
            }

            $body = $this->postJson(self::SHARE, ['selections' => $legs]);
            $code = $body['data']['shareCode'] ?? null;

            if ((int) ($body['bizCode'] ?? 0) !== 10000 || ! is_string($code) || $code === '') {
                Log::warning('SportyBet booking was rejected', [
                    'response' => Str::limit(json_encode($body) ?: '', 500),
                ]);

                return BookingResult::failed(
                    $this->rejectionMessage($body),
                    [],
                    ['status' => $body['bizCode'] ?? null],
                );
            }

            // Never present a code the bookmaker itself cannot resolve.
            $verified = $this->verifies($code, $legs);

            if ($verified === null) {
                return BookingResult::failed(
                    'SportyBet returned a code that could not be verified, so it was discarded. Try generating the code again in a moment.',
                    [],
                    ['code' => $code],
                );
            }

            return new BookingResult(
                BookingCodeStatus::Confirmed,
                $code,
                'SportyBet confirmed the code. Open the SportyBet betslip and load it to stake.',
                [],
                ['status' => 10000, 'deadline' => $verified],
                filled($verified) ? Carbon::createFromTimestampMs((int) $verified) : null,
            );
        } catch (SportyBetRateLimited) {
            Log::warning('SportyBet rate limited a booking attempt');

            return BookingResult::failed(
                'SportyBet is limiting code requests right now. Please wait a minute and try again. Nothing was created.',
            );
        } catch (SportyBetUnavailable $exception) {
            Log::warning('SportyBet booking was unavailable', ['error' => $exception->getMessage()]);

            return BookingResult::failed(
                'SportyBet could not be reached or did not answer correctly. This is temporary, so wait a minute and try again. Nothing was created.',
            );
        } catch (Throwable $exception) {
            Log::warning('SportyBet booking failed', ['error' => $exception->getMessage()]);

            return BookingResult::failed('SportyBet could not be reached. No code was created.');
        }
    }

    /**
     * Market codes this bookmaker can actually book.
     *
     * @return array<int, string>
     */
    public function supportedMarketCodes(): array
    {
        return array_keys(self::MARKETS);
    }

    /**
     * Scan the real SportyBet event-detail market list for a fixture.
     *
     * The lightweight listing feed only carries one scan market, so relying on
     * it made Betly miss markets SportyBet actually lists (1X2, double chance,
     * BTTS, goal lines, half-time lines, team streaks). This loads the event
     * detail once (cached) and records every supported market/outcome Betly
     * can map, so predictions and slip creation stay aligned with the book.
     *
     * @return array<string, mixed>|null
     */
    public function marketOddsFor(Fixture $fixture): ?array
    {
        $fixture->loadMissing(['homeTeam', 'awayTeam']);

        if (! $fixture->homeTeam || ! $fixture->awayTeam || ! $fixture->kickoff_at) {
            return null;
        }

        try {
            $sport = strtolower((string) ($fixture->sport ?: 'football'));
            $event = $this->matchEvent(
                $this->events($this->hoursAheadFor($fixture->kickoff_at), $sport),
                (string) $fixture->homeTeam->name,
                (string) $fixture->awayTeam->name,
                $fixture->kickoff_at,
            );

            if (! $event || empty($event['eventId'])) {
                return null;
            }

            $detail = $this->eventDetail((string) $event['eventId']);
            $markets = data_get($detail, 'data.markets');

            if (! is_array($markets)) {
                return null;
            }

            return $this->parseMarketOdds($markets, (string) $event['eventId']);
        } catch (SportyBetRateLimited|SportyBetUnavailable $exception) {
            throw $exception;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Bulk-load full market snapshots for many fixtures from one paged feed.
     *
     * The booking feed is intentionally light (marketId=1 only). Adding every
     * supported market id to the listing request returns each event's complete
     * market tree, so a full card can be crawled in a handful of pages instead
     * of one rate-limited event-detail call per fixture.
     *
     * @param  Collection<int, Fixture>  $fixtures
     * @return array<int, array<string, mixed>|null> keyed by fixture id
     */
    public function marketOddsForFixtures(Collection $fixtures): array
    {
        $results = [];
        $fixtures->each(fn (Fixture $fixture) => $fixture->loadMissing(['homeTeam', 'awayTeam']));

        $bySport = $fixtures
            ->filter(fn (Fixture $fixture): bool => $fixture->homeTeam && $fixture->awayTeam && $fixture->kickoff_at)
            ->groupBy(fn (Fixture $fixture): string => strtolower((string) ($fixture->sport ?: 'football')));

        foreach ($bySport as $sport => $sportFixtures) {
            $hours = $sportFixtures
                ->map(fn (Fixture $fixture): int => max(1, (int) ceil(now()->diffInMinutes($fixture->kickoff_at, false) / 60) + 1))
                ->max() ?? 24;

            $feed = $this->marketEvents($hours, $sport);

            foreach ($sportFixtures as $fixture) {
                if (in_array($sport, ['basketball', 'boxing'], true)) {
                    // Those sports have dedicated parsers and booking markets.
                    continue;
                }

                $event = $this->matchEvent(
                    $feed,
                    (string) $fixture->homeTeam->name,
                    (string) $fixture->awayTeam->name,
                    $fixture->kickoff_at,
                );

                if (! $event || empty($event['eventId'])) {
                    $results[$fixture->id] = null;

                    continue;
                }

                $markets = $event['markets'] ?? null;

                if (! is_array($markets) || ! $this->marketsHaveOdds($markets)) {
                    $results[$fixture->id] = $this->marketOddsFor($fixture);

                    continue;
                }

                $snapshot = $this->parseMarketOdds($markets, (string) $event['eventId']);

                // The listing feed omits a few extra goal lines (for example
                // 0.5 or the 3.5 first-half line). Keep markets already
                // verified through a complete event-detail snapshot so we do
                // not erase valid lines between crawls.
                $previous = data_get($fixture->external_payload ?? [], 'odds_bookmakers.sportybet');

                if (is_array($previous) && ($previous['markets_complete'] ?? false) === true) {
                    foreach ((array) ($previous['markets'] ?? []) as $code => $outcomes) {
                        if (is_array($outcomes) && isset(self::MARKETS[$code]) && ! isset($snapshot['markets'][$code])) {
                            $snapshot['markets'][$code] = $outcomes;
                        }
                    }

                    foreach ($previous as $key => $value) {
                        if ((str_starts_with($key, 'over_') || str_starts_with($key, 'under_'))
                            && $value !== null
                            && array_key_exists($key, $snapshot)
                            && $snapshot[$key] === null) {
                            $snapshot[$key] = $value;
                        }
                    }
                }

                $results[$fixture->id] = $snapshot;
            }
        }

        return $results;
    }

    /**
     * @param  array<int, mixed>  $markets
     */
    private function marketsHaveOdds(array $markets): bool
    {
        foreach ($markets as $market) {
            foreach ((array) data_get($market, 'outcomes', []) as $outcome) {
                if (is_array($outcome) && is_numeric($outcome['odds'] ?? null)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function eventDetail(string $eventId): ?array
    {
        return Cache::remember(
            'sportybet:event:'.$eventId,
            now()->addMinutes(20),
            function () use ($eventId): ?array {
                try {
                    $body = $this->getJson(self::EVENT, ['eventId' => $eventId]);

                    return (int) ($body['bizCode'] ?? 0) === 10000 ? $body : null;
                } catch (SportyBetRateLimited|SportyBetUnavailable $exception) {
                    throw $exception;
                } catch (Throwable) {
                    return null;
                }
            },
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $markets
     * @return array<string, mixed>
     */
    private function parseMarketOdds(array $markets, string $eventId): array
    {
        $lines = [];

        foreach ([0.5, 1.5, 2.5, 3.5, 4.5, 5.5] as $line) {
            $key = str_replace('.', '_', (string) $line);
            $lines['over_'.$key] = null;
            $lines['under_'.$key] = null;
        }

        $structured = [];

        foreach ($markets as $market) {
            if (! is_array($market)) {
                continue;
            }

            $marketId = (string) ($market['id'] ?? '');
            $specifier = trim((string) ($market['specifier'] ?? ''));
            $oddsById = [];

            foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                if (! is_array($outcome) || ! is_numeric($outcome['odds'] ?? null)) {
                    continue;
                }

                if (isset($outcome['isActive']) && ! (bool) $outcome['isActive']) {
                    continue;
                }

                $oddsById[(string) ($outcome['id'] ?? '')] = (float) $outcome['odds'];
            }

            if ($oddsById === []) {
                continue;
            }

            if ($marketId === '18' && preg_match('/total=([0-9.]+)/', $specifier, $matches)) {
                $line = (float) $matches[1];
                $key = str_replace('.', '_', (string) $line);

                if (array_key_exists('over_'.$key, $lines)) {
                    $lines['over_'.$key] = $oddsById['12'] ?? $lines['over_'.$key];
                    $lines['under_'.$key] = $oddsById['13'] ?? $lines['under_'.$key];
                }
            }

            // Football (and other non-basketball) Asian Handicap is market 16
            // with ids 1714 Home / 1715 Away. Store the level line (0).
            if ($marketId === '16' && preg_match('/hcp=(-?[0-9.]+)/', $specifier, $matches)
                && abs((float) $matches[1]) < 0.001) {
                if (isset($oddsById['1714'])) {
                    $structured['point_spread']['home'] = $oddsById['1714'];
                }
                if (isset($oddsById['1715'])) {
                    $structured['point_spread']['away'] = $oddsById['1715'];
                }
            }

            foreach (self::MARKETS as $marketCode => $definition) {
                if ($definition['market'] !== $marketId) {
                    continue;
                }

                if ($definition['line'] !== null) {
                    if (! preg_match('/total=([0-9.]+)/', $specifier, $matches)
                        || abs((float) $matches[1] - (float) $definition['line']) > 0.001) {
                        continue;
                    }
                } elseif ($specifier !== '') {
                    continue;
                }

                foreach ($definition['outcomes'] as $outcomeCode => $outcomeId) {
                    if (! isset($oddsById[$outcomeId]) || $oddsById[$outcomeId] <= 1.0) {
                        continue;
                    }

                    $structured[$marketCode][$outcomeCode] = $oddsById[$outcomeId];
                }
            }
        }

        return [
            'source' => 'sportybet',
            'event_id' => $eventId,
            ...$lines,
            'markets' => $structured,
            'markets_complete' => true,
        ];
    }

    /**
     * Full basketball market lines for one fixture, used for prediction inputs
     * and exact-line booking.
     *
     * @return array<string, mixed>|null
     */
    public function basketballOddsFor(Fixture $fixture): ?array
    {
        $fixture->loadMissing(['homeTeam', 'awayTeam']);

        if (! $fixture->homeTeam || ! $fixture->awayTeam || ! $fixture->kickoff_at) {
            return null;
        }

        try {
            $event = $this->matchEvent(
                $this->events($this->hoursAheadFor($fixture->kickoff_at), 'basketball'),
                (string) $fixture->homeTeam->name,
                (string) $fixture->awayTeam->name,
                $fixture->kickoff_at,
            );

            if (! $event || empty($event['eventId'])) {
                return null;
            }

            $detail = $this->getJson(self::EVENT, ['eventId' => (string) $event['eventId']]);
            $markets = data_get($detail, 'data.markets');

            if (! is_array($markets)) {
                return null;
            }

            $spread = $this->balancedBasketballMarket($markets, '223', '/hcp=(-?[0-9.]+)/', ['home' => '1714', 'away' => '1715']);
            $total = $this->balancedBasketballMarket($markets, '225', '/total=([0-9.]+)/', ['over' => '12', 'under' => '13']);
            $homeTotal = $this->balancedBasketballMarket($markets, '227', '/total=([0-9.]+)/', ['over' => '12', 'under' => '13']);
            $awayTotal = $this->balancedBasketballMarket($markets, '228', '/total=([0-9.]+)/', ['over' => '12', 'under' => '13']);
            $freeThrows = $this->balancedBasketballMarket($markets, '900974', '/total=([0-9.]+)/', ['over' => '12', 'under' => '13']);

            if ($spread === null && $total === null && $homeTotal === null && $awayTotal === null && $freeThrows === null) {
                return null;
            }

            $result = [
                'source' => 'sportybet',
                'event_id' => (string) $event['eventId'],
                'point_spread_line' => $spread !== null ? -1.0 * (float) $spread['line'] : null,
                'home_handicap' => $spread['line'] ?? null,
                'point_spread_odds' => $spread['odds'] ?? null,
                'points_total_line' => $total['line'] ?? null,
                'total_points_odds' => $total['odds'] ?? null,
                'home_team_points_line' => $homeTotal['line'] ?? null,
                'home_team_points_odds' => $homeTotal['odds'] ?? null,
                'away_team_points_line' => $awayTotal['line'] ?? null,
                'away_team_points_odds' => $awayTotal['odds'] ?? null,
                'free_throws_total_line' => $freeThrows['line'] ?? null,
                'free_throws_odds' => $freeThrows['odds'] ?? null,
            ];

            return array_filter($result, fn (mixed $value): bool => $value !== null);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $markets
     * @param  array<string, string>  $outcomeIds
     * @return array{line: float, odds: array<string, float>}|null
     */
    private function balancedBasketballMarket(array $markets, string $marketId, string $linePattern, array $outcomeIds): ?array
    {
        $best = null;
        $bestGap = INF;

        foreach ($markets as $market) {
            if (! is_array($market) || (string) ($market['id'] ?? '') !== $marketId) {
                continue;
            }

            $specifier = (string) ($market['specifier'] ?? '');

            if (! preg_match($linePattern, $specifier, $matches) || ! is_numeric($matches[1])) {
                continue;
            }

            $oddsById = [];

            foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                if (! is_array($outcome) || ! is_numeric($outcome['odds'] ?? null)) {
                    continue;
                }

                $oddsById[(string) ($outcome['id'] ?? '')] = (float) $outcome['odds'];
            }

            $picked = [];

            foreach ($outcomeIds as $code => $outcomeId) {
                if (! isset($oddsById[$outcomeId]) || $oddsById[$outcomeId] <= 1.0) {
                    continue 2;
                }

                $picked[$code] = $oddsById[$outcomeId];
            }

            $values = array_values($picked);
            $gap = abs((1 / $values[0]) - (1 / $values[1]));

            if ($gap < $bestGap) {
                $bestGap = $gap;
                $best = ['line' => (float) $matches[1], 'odds' => $picked];
            }
        }

        return $best;
    }

    /**
     * Goal-line prices for an upcoming fixture, used to verify that a market
     * is actually playable before Betly publishes it.
     *
     * The listing feed is queried for its goal-total market so every event in
     * the response carries the lines SportyBet is currently offering. Any
     * parsing surprise returns null ("unknown"), never "not offered": a missing
     * check must not hide a genuine selection.
     *
     * @return array<string, float|null>|null
     */
    public function goalLineOddsFor(Fixture $fixture): ?array
    {
        $fixture->loadMissing(['homeTeam', 'awayTeam']);

        if (! $fixture->homeTeam || ! $fixture->awayTeam || ! $fixture->kickoff_at) {
            return null;
        }

        try {
            $event = $this->matchEvent(
                $this->goalLineEvents($this->hoursAheadFor($fixture->kickoff_at)),
                (string) $fixture->homeTeam->name,
                (string) $fixture->awayTeam->name,
                $fixture->kickoff_at,
            );
        } catch (Throwable) {
            return null;
        }

        if (! $event) {
            return null;
        }

        $lines = [];

        foreach ([0.5, 1.5, 2.5, 3.5, 4.5, 5.5] as $line) {
            $key = str_replace('.', '_', (string) $line);
            $lines['over_'.$key] = null;
            $lines['under_'.$key] = null;
        }

        $markets = $event['markets'] ?? $event['marketList'] ?? [];

        if (! is_array($markets)) {
            return ['source' => 'sportybet', ...$lines];
        }

        foreach ($markets as $market) {
            if (! is_array($market) || (string) ($market['id'] ?? '') !== '18') {
                continue;
            }

            $specifier = (string) ($market['specifier'] ?? '');
            preg_match('/total=([0-9.]+)/', $specifier, $matches);

            $line = isset($matches[1]) ? (float) $matches[1] : 0.0;
            $key = str_replace('.', '_', (string) $line);

            if (! array_key_exists('over_'.$key, $lines)) {
                continue;
            }

            foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                if (! is_array($outcome) || ! is_numeric($outcome['odds'] ?? null)) {
                    continue;
                }

                $desc = strtolower((string) ($outcome['desc'] ?? ''));
                $id = (string) ($outcome['id'] ?? '');

                if ($id === '12' || str_contains($desc, 'over')) {
                    $lines['over_'.$key] = (float) $outcome['odds'];
                } elseif ($id === '13' || str_contains($desc, 'under')) {
                    $lines['under_'.$key] = (float) $outcome['odds'];
                }
            }
        }

        return ['source' => 'sportybet', ...$lines];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function goalLineEvents(int $hours): array
    {
        $timeline = min(24 * 45, max(24, (int) (ceil($hours / 24) * 24)));
        $key = 'sportybet:goallines:'.$timeline;

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $query = [
            'sportId' => 'sr:sport:1',
            'marketId' => '18',
            'pageSize' => 100,
            'option' => 2,
            'timeline' => $timeline,
            'pageNum' => 1,
        ];

        $events = [];

        try {
            $data = $this->getJson(self::FEED, $query)['data'] ?? [];
            $events = $this->collectEvents($data);
        } catch (Throwable) {
            return [];
        }

        if ($events !== []) {
            Cache::put($key, $events, now()->addMinutes(30));
        }

        return $events;
    }

    private function hoursAheadFor(Carbon $kickoff): int
    {
        return max(1, (int) ceil(now()->diffInMinutes($kickoff, false) / 60) + 1);
    }

    public function supports(BettingSlip $slip): bool
    {
        $slip->loadMissing('selections.prediction.market');

        return $slip->selections->isNotEmpty()
            && $slip->selections->every(
                fn (BettingSlipSelection $selection): bool => isset(self::MARKETS[$this->marketCode($selection) ?? '']),
            );
    }

    /**
     * Pre-fetch the feed so a user's first code generation is fast.
     */
    public function warm(int $hours): int
    {
        return count($this->events(max(1, $hours)));
    }

    /**
     * @param  array<int, string>  $items
     */
    private function listWords(array $items): string
    {
        $items = array_values(array_unique($items));

        if (count($items) <= 1) {
            return $items[0] ?? 'that market';
        }

        $last = array_pop($items);

        return implode(', ', $items).' and '.$last;
    }

    private function marketCode(BettingSlipSelection $selection): ?string
    {
        return $selection->prediction?->market?->code ?? self::MARKET_NAMES[$selection->market_name] ?? null;
    }

    private function outcomeCode(BettingSlipSelection $selection): ?string
    {
        return $selection->prediction?->outcome_code;
    }

    /**
     * The feed only needs to reach the latest kick-off in the slip.
     */
    private function hoursAhead(BettingSlip $slip): int
    {
        $latest = $slip->selections
            ->pluck('kickoff_at')
            ->filter()
            ->sortDesc()
            ->first();

        if (! $latest) {
            return 24;
        }

        $hours = (int) ceil(now()->diffInMinutes(Carbon::parse($latest), false) / 60) + 1;

        return max(1, $hours);
    }

    /**
     * @param  array<string, mixed>|null  $event
     * @return array<string, mixed>|null
     */
    private function legFor(BettingSlipSelection $selection, ?array $event): ?array
    {
        $market = self::MARKETS[$this->marketCode($selection) ?? ''] ?? null;
        $marketCode = $this->marketCode($selection) ?? '';
        $outcomes = $market['outcomes'] ?? [];

        if ($marketCode === 'match_result' && strtolower((string) ($selection->fixture?->sport ?: 'football')) === 'tennis') {
            // Tennis match-winner is a two-way market: 1 home, 2 away.
            $outcomes = ['home' => '1', 'away' => '2'];
        }

        if ($marketCode === 'match_result' && strtolower((string) ($selection->fixture?->sport ?: '')) === 'table_tennis') {
            // Table-tennis winner market uses outcomes 4 (Home) and 5 (Away).
            $outcomes = ['home' => '4', 'away' => '5'];
        }

        if ($marketCode === 'match_result' && in_array(strtolower((string) ($selection->fixture?->sport ?: '')), ['basketball', 'boxing'], true)) {
            $outcomes = ['home' => '4', 'away' => '5'];
        }

        $outcome = $outcomes[$this->outcomeCode($selection) ?? ''] ?? null;

        if ($market === null || $outcome === null || ! $selection->kickoff_at || $event === null) {
            return null;
        }

        if (strtolower((string) ($selection->fixture?->sport ?: '')) === 'boxing'
            && $marketCode === 'match_result') {
            return [
                'eventId' => (string) $event['eventId'],
                'marketId' => '186',
                'specifier' => null,
                'outcomeId' => $outcome,
            ];
        }

        if (strtolower((string) ($selection->fixture?->sport ?: '')) === 'basketball'
            && $marketCode === 'match_result') {
            return [
                'eventId' => (string) $event['eventId'],
                'marketId' => '219',
                'specifier' => null,
                'outcomeId' => $outcome,
            ];
        }

        if (strtolower((string) ($selection->fixture?->sport ?: '')) === 'table_tennis'
            && in_array($marketCode, ['match_result', 'total_points', 'point_spread', 'first_game_total_points'], true)) {
            $line = $selection->prediction?->line;

            if ($marketCode === 'match_result') {
                return [
                    'eventId' => (string) $event['eventId'],
                    'marketId' => '186',
                    'specifier' => null,
                    'outcomeId' => $outcome,
                ];
            }

            if ($line === null) {
                return null;
            }

            $specifier = match ($marketCode) {
                'total_points' => 'total='.self::formatLine((float) $line),
                'first_game_total_points' => 'total='.self::formatLine((float) $line).'|gamenr=1',
                default => 'hcp='.self::formatLine(-1.0 * (float) $line),
            };

            return [
                'eventId' => (string) $event['eventId'],
                'marketId' => match ($marketCode) {
                    'total_points' => '238',
                    'first_game_total_points' => '247',
                    default => '237',
                },
                'specifier' => $specifier,
                'outcomeId' => $outcome,
            ];
        }

        if ($marketCode === 'point_spread'
            && ! in_array(strtolower((string) ($selection->fixture?->sport ?: '')), ['basketball', 'table_tennis'], true)) {
            $line = (float) ($selection->prediction?->line ?? 0.0);

            return [
                'eventId' => (string) $event['eventId'],
                'marketId' => '16',
                'specifier' => 'hcp='.self::formatLine($line),
                'outcomeId' => $outcome,
            ];
        }

        if (in_array($marketCode, ['point_spread', 'total_points', 'team_points', 'total_free_throws'], true)) {
            if (strtolower((string) ($selection->fixture?->sport ?: '')) !== 'basketball') {
                return null;
            }

            $line = $selection->prediction?->line;

            if ($line === null) {
                return null;
            }

            $specifier = $marketCode === 'point_spread'
                ? 'hcp='.self::formatLine(-1.0 * (float) $line)
                : 'total='.self::formatLine((float) $line);
            $marketId = match ($marketCode) {
                'point_spread' => '223',
                'total_points' => '225',
                'team_points' => '227',
                'total_free_throws' => '900974',
            };

            // SportyBet validates the market and outcome when the coupon is shared,
            // so betting is never blocked by a market-detail lookup that the rate
            // limiter can refuse on a large slip.
            return [
                'eventId' => (string) $event['eventId'],
                'marketId' => $marketId,
                'specifier' => $specifier,
                'outcomeId' => $outcome,
            ];
        }

        // SportyBet validates the market and outcome when the coupon is shared,
        // so betting is never blocked by a market-detail lookup that the rate
        // limiter can refuse on a large slip.
        return [
            'eventId' => (string) $event['eventId'],
            'marketId' => $market['market'],
            'specifier' => $market['line'] !== null ? 'total='.$market['line'] : null,
            'outcomeId' => $outcome,
        ];
    }

    public static function formatLine(float $line): string
    {
        $formatted = number_format($line, 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $feed
     * @return array<string, mixed>|null
     */
    private function matchEvent(array $feed, string $home, string $away, ?Carbon $kickoff): ?array
    {
        if (! $kickoff) {
            return null;
        }

        $best = null;
        $bestGap = null;

        $home = $this->normalizedCompetitorName($home);
        $away = $this->normalizedCompetitorName($away);

        foreach ($feed as $event) {
            if (! is_array($event) || ! isset($event['homeTeamName'], $event['awayTeamName'])) {
                continue;
            }

            $eventHome = $this->normalizedCompetitorName((string) $event['homeTeamName']);
            $eventAway = $this->normalizedCompetitorName((string) $event['awayTeamName']);

            // Simulated Reality League events mirror real club names but are
            // different simulated matches, so never substitute them for a
            // real fixture's booking code.
            if (preg_match('/\bSRL\b/i', $eventHome.' '.$eventAway) === 1) {
                continue;
            }

            if (! $this->teamMatches($eventHome, $home) || ! $this->teamMatches($eventAway, $away)) {
                continue;
            }

            $start = (int) ($event['estimateStartTime'] ?? 0);

            if ($start <= 0) {
                continue;
            }

            $gap = abs($start - $kickoff->getTimestampMs());

            // Feeds sometimes carry the same fixture from several providers
            // with slightly different kick-off times; keep the nearest one.
            if ($gap > 48 * 3600 * 1000) {
                continue;
            }

            if ($bestGap === null || $gap < $bestGap) {
                $best = $event;
                $bestGap = $gap;
            }
        }

        return $best;
    }

    private function rejectionMessage(array $body): string
    {
        $reason = strtolower((string) ($body['innerMsg'] ?? $body['message'] ?? ''));

        if (str_contains($reason, 'invalid outcome')
            || str_contains($reason, 'no market there')
            || str_contains($reason, 'invalid event')) {
            return 'SportyBet is no longer offering one of the selections in this slip (the market may be suspended). Remove that selection and try again. Nothing was created.';
        }

        return 'SportyBet rejected the coupon'.($body['message'] ?? '' ? ' ('.$body['message'].')' : '').'. No code was created.';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function events(int $hours, string $sport = 'football'): array
    {
        // Round up to whole days so nearby slips share one cached feed instead
        // of creating a new cache entry for every hour difference.
        $timeline = min(24 * 45, max(24, (int) (ceil($hours / 24) * 24)));
        $sportKey = match (strtolower($sport)) {
            'tennis' => 'sr:sport:5',
            'basketball' => 'sr:sport:2',
            'table_tennis' => 'sr:sport:20',
            'boxing' => 'sr:sport:10',
            default => 'sr:sport:1',
        };
        $cachePrefix = match (strtolower($sport)) {
            'tennis' => 'sportybet:tennis-feed:v2:',
            'basketball' => 'sportybet:basketball-feed:v2:',
            'table_tennis' => 'sportybet:table-tennis-feed:v2:',
            'boxing' => 'sportybet:boxing-feed:v2:',
            default => 'sportybet:feed:v2:',
        };
        $key = $cachePrefix.$timeline;

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $query = [
            'sportId' => $sportKey,
            'marketId' => self::SCAN_MARKET_IDS,
            'pageSize' => 100,
            // option=2 returns the complete card; option=1 only returns a
            // partial featured subset and drops lower-league fixtures.
            'option' => 2,
            'timeline' => $timeline,
        ];

        return $this->fetchUpcomingEvents($key, $query);
    }

    /**
     * Full-market variant of events(), used by the bulk market crawler.
     *
     * @return array<int, array<string, mixed>>
     */
    private function marketEvents(int $hours, string $sport = 'football'): array
    {
        $timeline = min(24 * 45, max(24, (int) (ceil($hours / 24) * 24)));
        $sportKey = match (strtolower($sport)) {
            'tennis' => 'sr:sport:5',
            'basketball' => 'sr:sport:2',
            'table_tennis' => 'sr:sport:20',
            'boxing' => 'sr:sport:10',
            default => 'sr:sport:1',
        };
        $key = 'sportybet:market-feed:v1:'.strtolower($sport).':'.$timeline;
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $marketIds = array_values(array_unique(array_map(
            fn (array $market): string => (string) $market['market'],
            self::MARKETS,
        )));

        // Football point spreads / Asian handicap use market 16, while the
        // generic point_spread mapping stores the basketball market 223.
        $marketIds[] = '16';

        $query = [
            'sportId' => $sportKey,
            'marketId' => implode(',', array_values(array_unique($marketIds))),
            'pageSize' => 100,
            'option' => 2,
            'timeline' => $timeline,
        ];

        return $this->fetchUpcomingEvents($key, $query);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    private function fetchUpcomingEvents(string $cacheKey, array $query): array
    {
        $data = $this->getJson(self::FEED, $query + ['pageNum' => 1])['data'] ?? [];
        $events = $this->collectEvents($data);
        $total = (int) ($data['totalNum'] ?? 0);
        $pages = min(20, (int) ceil($total / 100));

        if ($pages > 1) {
            // Fetch the remaining pages in small batches; a full window can
            // span several hundred events and a single large burst is limited.
            foreach (array_chunk(range(2, $pages), self::FEED_BATCH_SIZE) as $batch) {
                $responses = Http::pool(function ($pool) use ($batch, $query): array {
                    $requests = [];

                    foreach ($batch as $page) {
                        $requests[] = $pool->as((string) $page)
                            ->withHeaders($this->headers())
                            ->connectTimeout(8)
                            ->timeout(30)
                            ->get(self::FEED, $query + ['pageNum' => $page]);
                    }

                    return $requests;
                });

                foreach ($responses as $page => $response) {
                    if (! is_object($response) || ! method_exists($response, 'successful') || ! $response->successful()) {
                        throw new SportyBetUnavailable;
                    }

                    $body = $response->json() ?? [];

                    if ($this->isRateLimited($body)) {
                        // Retry through the single-request helper, which backs
                        // off and throws when the limiter is still active.
                        $body = $this->getJson(self::FEED, $query + ['pageNum' => (int) $page]);
                    }

                    if ((int) ($body['bizCode'] ?? 0) !== 10000) {
                        throw new SportyBetUnavailable;
                    }

                    $events = array_merge($events, $this->collectEvents($body['data'] ?? []));
                }
            }
        }

        if ($events !== []) {
            Cache::put($cacheKey, $events, now()->addMinutes(30));
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function collectEvents(array $data): array
    {
        $events = [];

        foreach (($data['tournaments'] ?? []) as $tournament) {
            foreach (($tournament['events'] ?? []) as $event) {
                if (is_array($event)) {
                    $events[] = $event;
                }
            }
        }

        return $events;
    }

    private function normalizedCompetitorName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);

        if (str_contains($name, ',')) {
            $parts = array_map('trim', explode(',', $name, 2));

            if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                return trim($parts[1].' '.$parts[0]);
            }
        }

        return $name;
    }

    private function teamMatches(string $sportyBet, string $ours): bool
    {
        return TeamNameMatcher::matches($sportyBet, $ours);
    }

    /**
     * @param  array<int, array<string, mixed>>  $legs
     * @return string|null The bracketed deadline when the code resolves, null when it does not.
     */
    private function verifies(string $code, array $legs): ?string
    {
        try {
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $response = Http::withHeaders($this->headers())
                    ->connectTimeout(5)
                    ->timeout(25)
                    ->get(self::SHARE.'/'.rawurlencode($code));

                $body = $response->json() ?? [];

                if ($this->isRateLimited($body)) {
                    if ($attempt < 3) {
                        Sleep::usleep(500_000 * $attempt);

                        continue;
                    }

                    throw new SportyBetRateLimited;
                }

                $data = $body['data'] ?? [];

                if (! $response->successful() || (int) ($body['bizCode'] ?? 0) !== 10000 || ($data['shareCode'] ?? null) !== $code) {
                    return null;
                }

                $listed = array_map(
                    fn (array $selection): string => implode('|', [
                        (string) ($selection['eventId'] ?? ''),
                        (string) ($selection['marketId'] ?? ''),
                        (string) ($selection['outcomeId'] ?? ''),
                    ]),
                    $data['ticket']['selections'] ?? [],
                );

                $expected = array_map(
                    fn (array $leg): string => implode('|', [$leg['eventId'], $leg['marketId'], $leg['outcomeId']]),
                    $legs,
                );

                if (count($listed) !== count($expected) || array_diff($expected, $listed) !== []) {
                    return null;
                }

                return isset($data['deadline']) ? (string) $data['deadline'] : '';
            }
        } catch (SportyBetRateLimited $exception) {
            throw $exception;
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function getJson(string $url, array $query = []): array
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $response = Http::withHeaders($this->headers())
                ->connectTimeout(8)
                ->timeout(30)
                ->get($url, $query);

            $body = $response->json() ?? [];

            if ($this->isRateLimited($body)) {
                if ($attempt < 3) {
                    Sleep::usleep(500_000 * $attempt);

                    continue;
                }

                throw new SportyBetRateLimited;
            }

            if (! $response->successful() || ! is_array($body) || (int) ($body['bizCode'] ?? 0) !== 10000) {
                throw new SportyBetUnavailable;
            }

            return $body;
        }

        throw new SportyBetRateLimited;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function postJson(string $url, array $payload): array
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $response = Http::withHeaders($this->headers())
                ->connectTimeout(8)
                ->timeout(30)
                ->post($url, $payload);

            $body = $response->json() ?? [];

            if ($this->isRateLimited($body)) {
                if ($attempt < 3) {
                    Sleep::usleep(500_000 * $attempt);

                    continue;
                }

                throw new SportyBetRateLimited;
            }

            if (! $response->successful() || ! is_array($body)) {
                throw new SportyBetUnavailable;
            }

            return $body;
        }

        throw new SportyBetRateLimited;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function isRateLimited(array $body): bool
    {
        return (int) ($body['bizCode'] ?? 0) === 19411
            || str_contains(strtolower((string) ($body['message'] ?? '')), 'rate limit');
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Accept' => 'application/json, text/plain, */*',
            'Content-Type' => 'application/json',
            'Origin' => 'https://www.sportybet.com',
            'Referer' => 'https://www.sportybet.com/ng/',
            'User-Agent' => self::USER_AGENT,
        ];
    }
}
