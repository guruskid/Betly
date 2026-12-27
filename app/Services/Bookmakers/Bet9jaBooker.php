<?php

namespace App\Services\Bookmakers;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Models\Fixture;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates real Bet9ja booking codes.
 *
 * Bet9ja generates a code for a guest betslip through its own sportsbook API.
 * We match each Betly selection to the live Bet9ja event and the correct odds
 * key, post the same betslip shape the Bet9ja website posts, then verify the
 * returned code through Bet9ja's public coupon endpoint. No code is invented
 * and no code is shown unless Bet9ja can load it back.
 */
class Bet9jaBooker
{
    private const PALIMPSEST = 'https://sports.bet9ja.com/desktop/feapi/PalimpsestAjax';

    private const COUPON = 'https://sports.bet9ja.com/desktop/feapi/CouponAjax';

    private const PLACE_BET = 'https://apigw.bet9ja.com/sportsbook/placebet';

    private const CACHE_VERSION = '1.333.2.253';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    /**
     * Betly market/outcome → Bet9ja odds key, sign and handicap line.
     *
     * @var array<string, array<string, array{key: string, sign: string, line: ?float}>>
     */
    private const MARKETS = [
        'match_result' => [
            'home' => ['key' => 'S_1X2_1', 'sign' => '1', 'line' => null],
            'draw' => ['key' => 'S_1X2_X', 'sign' => 'X', 'line' => null],
            'away' => ['key' => 'S_1X2_2', 'sign' => '2', 'line' => null],
        ],
        'double_chance' => [
            'home_or_draw' => ['key' => 'S_DC_1X', 'sign' => '1X', 'line' => null],
            'home_or_away' => ['key' => 'S_DC_12', 'sign' => '12', 'line' => null],
            'draw_or_away' => ['key' => 'S_DC_X2', 'sign' => 'X2', 'line' => null],
        ],
        'draw_no_bet' => [
            'home' => ['key' => 'S_DNB_1', 'sign' => '1', 'line' => null],
            'home_dnb' => ['key' => 'S_DNB_1', 'sign' => '1', 'line' => null],
            'away' => ['key' => 'S_DNB_2', 'sign' => '2', 'line' => null],
            'away_dnb' => ['key' => 'S_DNB_2', 'sign' => '2', 'line' => null],
        ],
        'btts' => [
            'yes' => ['key' => 'S_GGNG_Y', 'sign' => 'Y', 'line' => null],
            'no' => ['key' => 'S_GGNG_N', 'sign' => 'N', 'line' => null],
        ],
        'over_under_0_5' => [
            'over_0_5' => ['key' => 'S_OU@0.5_O', 'sign' => 'O', 'line' => 0.5],
            'under_0_5' => ['key' => 'S_OU@0.5_U', 'sign' => 'U', 'line' => 0.5],
        ],
        'over_under_1_5' => [
            'over_1_5' => ['key' => 'S_OU@1.5_O', 'sign' => 'O', 'line' => 1.5],
            'under_1_5' => ['key' => 'S_OU@1.5_U', 'sign' => 'U', 'line' => 1.5],
        ],
        'over_under_2_5' => [
            'over_2_5' => ['key' => 'S_OU@2.5_O', 'sign' => 'O', 'line' => 2.5],
            'under_2_5' => ['key' => 'S_OU@2.5_U', 'sign' => 'U', 'line' => 2.5],
        ],
        'over_under_3_5' => [
            'over_3_5' => ['key' => 'S_OU@3.5_O', 'sign' => 'O', 'line' => 3.5],
            'under_3_5' => ['key' => 'S_OU@3.5_U', 'sign' => 'U', 'line' => 3.5],
        ],
        'ht_result' => [
            'home' => ['key' => 'S_1X21T_1', 'sign' => '1', 'line' => null],
            'draw' => ['key' => 'S_1X21T_X', 'sign' => 'X', 'line' => null],
            'away' => ['key' => 'S_1X21T_2', 'sign' => '2', 'line' => null],
        ],
        'ht_over_under_1_5' => [
            'over_1_5' => ['key' => 'S_OU1T@1.5_O', 'sign' => 'O', 'line' => 1.5],
            'under_1_5' => ['key' => 'S_OU1T@1.5_U', 'sign' => 'U', 'line' => 1.5],
        ],
        'ht_over_under_0_5' => [
            'over_0_5' => ['key' => 'S_OU1T@0.5_O', 'sign' => 'O', 'line' => 0.5],
            'under_0_5' => ['key' => 'S_OU1T@0.5_U', 'sign' => 'U', 'line' => 0.5],
        ],
        'ht_over_under_2_5' => [
            'over_2_5' => ['key' => 'S_OU1T@2.5_O', 'sign' => 'O', 'line' => 2.5],
            'under_2_5' => ['key' => 'S_OU1T@2.5_U', 'sign' => 'U', 'line' => 2.5],
        ],
        'htft' => [
            'home_home' => ['key' => 'S_HTFT_1/1', 'sign' => '1/1', 'line' => null],
            'home_draw' => ['key' => 'S_HTFT_1/X', 'sign' => '1/X', 'line' => null],
            'home_away' => ['key' => 'S_HTFT_1/2', 'sign' => '1/2', 'line' => null],
            'draw_home' => ['key' => 'S_HTFT_X/1', 'sign' => 'X/1', 'line' => null],
            'draw_draw' => ['key' => 'S_HTFT_X/X', 'sign' => 'X/X', 'line' => null],
            'draw_away' => ['key' => 'S_HTFT_X/2', 'sign' => 'X/2', 'line' => null],
            'away_home' => ['key' => 'S_HTFT_2/1', 'sign' => '2/1', 'line' => null],
            'away_draw' => ['key' => 'S_HTFT_2/X', 'sign' => '2/X', 'line' => null],
            'away_away' => ['key' => 'S_HTFT_2/2', 'sign' => '2/2', 'line' => null],
        ],
    ];

    /**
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
        'Half-time Result' => 'ht_result',
        'Half-time Goals 0.5' => 'ht_over_under_0_5',
        'Half-time Goals 1.5' => 'ht_over_under_1_5',
        'Half-time Goals 2.5' => 'ht_over_under_2_5',
        'Half-time / Full-time' => 'htft',
        'Point Spread' => 'point_spread',
        'Total Points' => 'total_points',
        'Team Points' => 'team_points',
    ];

    public function book(BettingSlip $slip): BookingResult
    {
        $slip->loadMissing([
            'selections.prediction.market',
            'selections.fixture.homeTeam',
            'selections.fixture.awayTeam',
            'selections.fixture.league',
        ]);

        if ($slip->selections->isEmpty()) {
            return BookingResult::failed('This slip has no selections.');
        }

        $unsupported = $slip->selections->first(
            fn (BettingSlipSelection $selection): bool => $this->mapping($selection) === null,
        );

        if ($unsupported) {
            return BookingResult::failed(
                'Bet9ja codes are generated for 1X2, Double Chance, Draw No Bet, Both Teams To Score, '
                .'goal lines, half-time goal lines, half-time result and half-time/full-time. This slip includes a market Bet9ja cannot book automatically.',
            );
        }

        try {
            $lines = [];

            foreach ($slip->selections as $selection) {
                $line = $this->findLine($selection);

                if (! $line) {
                    return BookingResult::failed($this->missingLineMessage($selection));
                }

                $lines[] = $line;
            }

            $payload = $this->payload($lines);
            $response = Http::withHeaders($this->headers())
                ->withOptions(['version' => '2.0'])
                ->connectTimeout(8)
                ->timeout(30)
                ->asForm()
                ->post(self::PLACE_BET.'/BookABetV2?source=desktop&v_cache_version='.self::CACHE_VERSION, [
                    'BETSLIP' => json_encode($payload, JSON_THROW_ON_ERROR),
                    'IS_PASSBET' => 0,
                ]);

            $body = $response->json() ?? [];
            $code = data_get($body, 'data.0.RIS');

            if (! $response->successful() || ! is_string($code) || $code === '') {
                Log::warning('Bet9ja booking was rejected', [
                    'status' => $response->status(),
                    'response' => Str::limit($response->body(), 500),
                ]);

                return BookingResult::failed(
                    'Bet9ja rejected the coupon. No code was created.',
                    [],
                    ['status' => data_get($body, 'status')],
                );
            }

            $verified = $this->verifies($code);

            if ($verified === null) {
                return BookingResult::failed(
                    'Bet9ja created a code but the verification service is busy right now, so it was not stored. Wait a minute and try again.',
                    [],
                    ['code' => $code],
                );
            }

            if (! $verified) {
                return BookingResult::failed(
                    'Bet9ja returned a code that could not be loaded back, so it was discarded. Try generating the code again in a moment.',
                    [],
                    ['code' => $code],
                );
            }

            return new BookingResult(
                BookingCodeStatus::Confirmed,
                $code,
                'Bet9ja confirmed the code. Open Bet9ja, load the booking code and enter your own stake.',
                [],
                ['status' => data_get($body, 'status')],
            );
        } catch (BookmakerRateLimited) {
            Log::warning('Bet9ja rate limited a booking attempt');

            return BookingResult::failed(
                'Bet9ja is limiting code requests right now. Please wait a minute and try again. Nothing was created.',
            );
        } catch (BookmakerUnavailable $exception) {
            Log::warning('Bet9ja booking was unavailable', ['error' => $exception->getMessage()]);

            return BookingResult::failed(
                'Bet9ja could not be reached or did not answer correctly. This is temporary, so wait a minute and try again. Nothing was created.',
            );
        } catch (Throwable $exception) {
            Log::warning('Bet9ja booking failed', ['error' => $exception->getMessage()]);

            return BookingResult::failed('Bet9ja could not be reached. No code was created.');
        }
    }

    /**
     * Full market snapshot for an upcoming fixture from Bet9ja's event detail.
     *
     * @return array<string, mixed>|null
     */
    public function marketOddsFor(Fixture $fixture): ?array
    {
        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam']);

        if (! $fixture->homeTeam || ! $fixture->awayTeam || ! $fixture->kickoff_at) {
            return null;
        }

        $event = $this->findEvent(
            $fixture->homeTeam->name,
            $fixture->awayTeam->name,
            $fixture->kickoff_at,
            (string) ($fixture->league?->name ?? ''),
            (string) ($fixture->league?->country ?? ''),
        );

        if (! $event) {
            return null;
        }

        $detail = $this->eventDetail((int) ($event['ID'] ?? 0));
        $hasCompleteDetail = $detail !== null;
        $detail ??= $event;
        $odds = $detail['O'] ?? [];

        if (! is_array($odds) || $odds === []) {
            return null;
        }

        $home = $odds['S_1X2_1'] ?? null;
        $draw = $odds['S_1X2_X'] ?? null;
        $away = $odds['S_1X2_2'] ?? null;
        $hasOneXtwo = is_numeric($home) && is_numeric($draw) && is_numeric($away);

        $lines = [];

        // Store every goal line Bet9ja prices. A missing key is meaningful: on
        // the biggest favourites Bet9ja publishes only the Under side, and a
        // selection the bookmaker will not price can never become a code.
        foreach ([0.5, 1.5, 2.5, 3.5] as $line) {
            $side = str_replace('.', '_', (string) $line);
            $over = $odds['S_OU@'.$line.'_O'] ?? null;
            $under = $odds['S_OU@'.$line.'_U'] ?? null;

            $lines['over_'.$side] = is_numeric($over) ? (float) $over : null;
            $lines['under_'.$side] = is_numeric($under) ? (float) $under : null;
        }

        // Structured market prices let availability checks and value-edge
        // scoring use every market Bet9ja actually prices, not just 1X2 and
        // the goal lines.
        $markets = [];

        foreach (self::MARKETS as $marketCode => $outcomes) {
            if ($marketCode === 'draw_no_bet') {
                $outcomes = array_intersect_key($outcomes, array_flip(['home_dnb', 'away_dnb']));
            }

            $prices = [];

            foreach ($outcomes as $outcomeCode => $definition) {
                $price = $odds[$definition['key']] ?? null;

                if (is_numeric($price) && (float) $price > 1.0) {
                    $prices[$outcomeCode] = (float) $price;
                }
            }

            if ($prices !== []) {
                $markets[$marketCode] = $prices;
            }
        }

        $hasLines = collect($lines)->contains(fn (mixed $value): bool => $value !== null);

        if (! $hasOneXtwo && ! $hasLines && $markets === []) {
            return null;
        }

        return [
            ...($hasOneXtwo ? [
                'home' => (float) $home,
                'draw' => (float) $draw,
                'away' => (float) $away,
            ] : []),
            ...$lines,
            'markets' => $markets,
            'markets_complete' => $hasCompleteDetail,
            'source' => 'bet9ja',
        ];
    }

    /**
     * Market codes this bookmaker can actually book.
     *
     * @return array<int, string>
     */
    public function supportedMarketCodes(): array
    {
        return array_values(array_unique([
            ...array_keys(self::MARKETS),
            'point_spread',
            'total_points',
            'team_points',
        ]));
    }

    /**
     * Basketball totals/handicap odds for a fixture, parsed from the same
     * event-detail tree used for booking.
     *
     * @return array<string, mixed>|null
     */
    public function basketballOddsFor(Fixture $fixture): ?array
    {
        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam']);

        if (! $fixture->homeTeam || ! $fixture->awayTeam || ! $fixture->kickoff_at) {
            return null;
        }

        try {
            $event = $this->findEvent(
                (string) $fixture->homeTeam->name,
                (string) $fixture->awayTeam->name,
                $fixture->kickoff_at,
                (string) ($fixture->league?->name ?? ''),
                (string) ($fixture->league?->country ?? ''),
            );

            if (! $event) {
                return null;
            }

            $detail = $this->eventDetail((int) ($event['ID'] ?? 0));
            $odds = $detail['O'] ?? [];

            if (! is_array($odds) || $odds === []) {
                return null;
            }

            $spread = $this->balancedBasketballPair($odds, '/^B_H@(-?[0-9.]+)_([12])$/', '1', '2');
            $total = $this->balancedBasketballPair($odds, '/^B_OUN@([0-9.]+)_([OU])$/', 'O', 'U');
            $homeTotal = $this->balancedBasketballPair($odds, '/^B_OUH@([0-9.]+)_([OU])$/', 'O', 'U');
            $awayTotal = $this->balancedBasketballPair($odds, '/^B_OUA@([0-9.]+)_([OU])$/', 'O', 'U');

            if ($spread === null && $total === null && $homeTotal === null && $awayTotal === null) {
                return null;
            }

            $result = [
                'source' => 'bet9ja',
                'event_id' => (string) ($event['ID'] ?? ''),
                'point_spread_line' => $spread !== null ? -1.0 * (float) $spread['line'] : null,
                'home_handicap' => $spread['line'] ?? null,
                'point_spread_odds' => $spread !== null ? ['home' => $spread['odds']['first'], 'away' => $spread['odds']['second']] : null,
                'points_total_line' => $total['line'] ?? null,
                'total_points_odds' => $total !== null ? ['over' => $total['odds']['first'], 'under' => $total['odds']['second']] : null,
                'home_team_points_line' => $homeTotal['line'] ?? null,
                'home_team_points_odds' => $homeTotal !== null ? ['over' => $homeTotal['odds']['first'], 'under' => $homeTotal['odds']['second']] : null,
                'away_team_points_line' => $awayTotal['line'] ?? null,
                'away_team_points_odds' => $awayTotal !== null ? ['over' => $awayTotal['odds']['first'], 'under' => $awayTotal['odds']['second']] : null,
            ];

            return array_filter($result, fn (mixed $value): bool => $value !== null);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $odds
     * @return array{line: float, odds: array<string, float>}|null
     */
    private function balancedBasketballPair(array $odds, string $pattern, string $firstSide, string $secondSide): ?array
    {
        $lines = [];

        foreach ($odds as $key => $value) {
            if (! is_string($key) || ! is_numeric($value) || ! preg_match($pattern, $key, $matches)) {
                continue;
            }

            $lines[$matches[1]][$matches[2]] = (float) $value;
        }

        $best = null;
        $bestGap = INF;

        foreach ($lines as $line => $sides) {
            if (! isset($sides[$firstSide], $sides[$secondSide])) {
                continue;
            }

            if ($sides[$firstSide] <= 1.0 || $sides[$secondSide] <= 1.0) {
                continue;
            }

            $gap = abs((1 / $sides[$firstSide]) - (1 / $sides[$secondSide]));

            if ($gap < $bestGap) {
                $bestGap = $gap;
                $best = [
                    'line' => (float) $line,
                    'odds' => ['first' => $sides[$firstSide], 'second' => $sides[$secondSide]],
                ];
            }
        }

        return $best;
    }

    public function supports(BettingSlip $slip): bool
    {
        $slip->loadMissing('selections.prediction.market');

        return $slip->selections->isNotEmpty()
            && $slip->selections->every(fn (BettingSlipSelection $selection): bool => $this->mapping($selection) !== null);
    }

    /**
     * @return array{key: string, sign: string, line: ?float}|null
     */
    public static function formatLine(float $line): string
    {
        $formatted = number_format($line, 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }

    /**
     * @return array{key: string, sign: string, line: ?float}|null
     */
    private function mapping(BettingSlipSelection $selection): ?array
    {
        $market = $selection->prediction?->market?->code ?? self::MARKET_NAMES[$selection->market_name] ?? null;
        $outcome = $selection->prediction?->outcome_code;

        if ($market === null || $outcome === null) {
            return null;
        }

        if ($market === 'correct_score' && preg_match('/^(\d+)_(\d+)$/', $outcome, $score)) {
            return [
                'key' => 'S_CSFT_'.$score[1].':'.$score[2],
                'sign' => $score[1].':'.$score[2],
                'line' => null,
            ];
        }

        if (
            strtolower((string) ($selection->fixture?->sport ?? '')) === 'basketball'
            && in_array($market, ['point_spread', 'total_points', 'team_points'], true)
        ) {
            $line = $selection->prediction?->line;

            if ($line === null) {
                return null;
            }

            if ($market === 'point_spread') {
                $side = match ($outcome) {
                    'home' => '1',
                    'away' => '2',
                    default => null,
                };
                $handicap = -1.0 * (float) $line;

                return $side === null ? null : [
                    'key' => 'B_H@'.self::formatLine($handicap).'_'.$side,
                    'sign' => $side,
                    'line' => $handicap,
                ];
            }

            $side = match ($outcome) {
                'over' => 'O',
                'under' => 'U',
                default => null,
            };

            if ($side === null) {
                return null;
            }

            $prefix = $market === 'total_points' ? 'B_OUN' : 'B_OUH';

            return [
                'key' => $prefix.'@'.self::formatLine((float) $line).'_'.$side,
                'sign' => $side,
                'line' => (float) $line,
            ];
        }

        if ($market === 'corners_over_under' && preg_match('/^(over|under)_(\d+)_(\d+)$/', $outcome, $line)) {
            $goals = $line[2].'.'.$line[3];
            $side = $line[1] === 'over' ? 'O' : 'U';

            return [
                'key' => 'S_OUCORNERS@'.$goals.'_'.$side,
                'sign' => $side,
                'line' => (float) $goals,
            ];
        }

        return self::MARKETS[$market][$outcome] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    /**
     * Explain why a leg cannot be booked. "Not listed" and "listed, but the
     * line is hidden" are very different problems, and the second one is what
     * happens on the biggest favourites: Bet9ja prices Under 0.5 at 24.00 and
     * does not publish Over 0.5 at all.
     */
    private function missingLineMessage(BettingSlipSelection $selection): string
    {
        $mapping = $this->mapping($selection);
        $fixture = $selection->fixture;
        $label = $selection->home_team_name.' vs '.$selection->away_team_name;
        $days = $selection->kickoff_at ? (int) now()->diffInDays($selection->kickoff_at) : null;
        $window = $days !== null && $days > 14
            ? " This fixture is {$days} days away, and Bet9ja usually opens markets 7–14 days before kick-off."
            : '';

        if ($mapping === null || ! $fixture) {
            return 'Bet9ja does not currently list '.$label.' ('.$selection->outcome_label.').'.$window.' Nothing was created.';
        }

        $event = $this->findEvent(
            (string) $selection->home_team_name,
            (string) $selection->away_team_name,
            $selection->kickoff_at,
            (string) ($fixture->league?->name ?? ''),
            (string) ($fixture->league?->country ?? ''),
        );

        if (! $event) {
            $alternative = $this->otherBookmakersFor($selection);

            return 'Bet9ja does not currently list '.$label.' ('.$selection->outcome_label.').'
                .($alternative !== '' ? ' '.$alternative : '')
                .$window.' Nothing was created.';
        }

        $odds = ($this->eventDetail((int) ($event['ID'] ?? 0)) ?? $event)['O'] ?? [];
        $sibling = null;

        // e.g. S_OU@0.5_O → S_OU@0.5_U: if the other side is priced, the line
        // exists but this side is suspended or too short to publish.
        if (str_ends_with((string) $mapping['key'], '_O')) {
            $sibling = substr((string) $mapping['key'], 0, -2).'_U';
        } elseif (str_ends_with((string) $mapping['key'], '_U')) {
            $sibling = substr((string) $mapping['key'], 0, -2).'_O';
        }

        $alternative = $this->otherBookmakersFor($selection);

        if ($sibling !== null && is_numeric($odds[$sibling] ?? null)) {
            $other = str_ends_with($sibling, '_U') ? 'Under' : 'Over';

            return 'Bet9ja is listing '.$label.' but is not offering '.$selection->outcome_label
                .' right now — only the '.$other.' side is priced, which usually means the line is suspended or too short to publish. '
                .$alternative.' Nothing was created.';
        }

        return 'Bet9ja is listing '.$label.' but has no '.$selection->outcome_label
            .' market for it right now.'.$alternative.$window.' Nothing was created.';
    }

    /**
     * "BetKing does list it" — so the next attempt goes to the right book.
     */
    private function otherBookmakersFor(BettingSlipSelection $selection): string
    {
        $fixture = $selection->fixture;
        $marketCode = $selection->prediction?->market?->code ?? self::MARKET_NAMES[$selection->market_name] ?? null;

        if (! $fixture || $marketCode === null) {
            return '';
        }

        $offering = MarketAvailability::bookmakersForSelection(
            $fixture,
            $marketCode,
            $selection->prediction?->outcome_code,
        );

        $others = array_values(array_filter(
            $offering ?? [],
            fn (string $slug): bool => $slug !== 'bet9ja',
        ));

        return $others === []
            ? ''
            : MarketAvailability::alternatives($others).' — create this code with '
                .implode(' or ', array_map(fn (string $slug): string => MarketAvailability::LABELS[$slug] ?? $slug, $others)).'.';
    }

    private function findLine(BettingSlipSelection $selection): ?array
    {
        $mapping = $this->mapping($selection);
        $fixture = $selection->fixture;

        if ($mapping === null || ! $fixture) {
            return null;
        }

        $event = $this->findEvent(
            (string) $selection->home_team_name,
            (string) $selection->away_team_name,
            $selection->kickoff_at,
            (string) ($fixture->league?->name ?? ''),
            (string) ($fixture->league?->country ?? ''),
        );

        if (! $event) {
            return null;
        }

        $odd = $event['O'][$mapping['key']] ?? null;

        // List responses carry a reduced market set for some competitions.
        // The event detail endpoint carries the full odds tree.
        if (! is_numeric($odd)) {
            $detail = $this->eventDetail((int) ($event['ID'] ?? 0));

            if ($detail !== null) {
                $event = $detail;
                $odd = $event['O'][$mapping['key']] ?? null;
            }
        }

        if (! is_numeric($odd)) {
            return null;
        }

        $eventId = (int) ($event['ID'] ?? 0);
        $eventKey = $eventId.'$'.$mapping['key'];
        $league = 'Soccer '.($event['SG'] ?? '').' - '.($event['GN'] ?? '');
        $startDate = str_replace('-', '/', (string) ($event['STARTDATE'] ?? ''));

        return [
            'key' => $eventKey,
            'event_id' => $eventId,
            'event_code' => (string) ($event['C'] ?? $eventId),
            'event_name' => str_replace(' - ', ' v ', (string) ($event['DS'] ?? '')),
            'market' => (string) ($selection->market_name ?: $selection->prediction?->market?->name),
            'sid' => $mapping['key'],
            'sign' => $mapping['sign'],
            'league' => $league,
            'sg' => 'Soccer '.($event['SG'] ?? ''),
            'start_date' => $startDate,
            'odd' => (float) $odd,
            'handicap' => $mapping['line'] !== null ? (string) $mapping['line'] : '',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function payload(array $lines): array
    {
        $odds = [];

        foreach ($lines as $line) {
            $odds[$line['key']] = $line['odd'];
        }

        $total = array_reduce($lines, fn (float $carry, array $line): float => $carry * $line['odd'], 1.0);

        // Bet9ja's single-line and accumulator tabs use different bet-type
        // markers. An accumulator is BSTYPE/TAB 1; a one-line slip is 3.
        $multiple = count($lines) > 1;

        return [
            'BETS' => [[
                'BSTYPE' => $multiple ? 1 : 3,
                'TAB' => $multiple ? 1 : 3,
                'NUMLINES' => count($lines),
                'COMB' => 1,
                'TYPE' => 1,
                'STAKE' => 0,
                'POTWINMIN' => 0,
                'POTWINMAX' => 0,
                'BONUSMIN' => '0',
                'BONUSMAX' => '0',
                'ODDMIN' => round($total, 3),
                'ODDMAX' => round($total, 3),
                'ODDS' => $odds,
                'FIXED' => (object) [],
            ]],
            'EVS' => collect($lines)->mapWithKeys(fn (array $line): array => [
                $line['key'] => [
                    'id' => $line['key'],
                    'eventId' => $line['event_id'],
                    'eventCode' => $line['event_code'],
                    'eventName' => $line['event_name'],
                    'market' => $line['market'],
                    'sid' => $line['sid'],
                    'sign' => $line['sign'],
                    'GN' => $line['league'],
                    'leagueName' => $line['league'],
                    'SG' => $line['sg'],
                    'startdate' => $line['start_date'],
                    'oddValue' => $line['odd'],
                    'hnd' => $line['handicap'],
                    'sportName' => '',
                ],
            ])->all(),
            'IMPERSONIZE' => 0,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findEvent(string $home, string $away, ?Carbon $kickoff, string $leagueName, string $leagueCountry = ''): ?array
    {
        if (! $kickoff) {
            return null;
        }

        $kickoff = $kickoff->copy()->setTimezone('Africa/Lagos');
        $date = $kickoff->toDateString();

        foreach ($this->groupsFor($date, $leagueName, $leagueCountry) as $group) {
            foreach ($this->eventsFor((string) $group['gid'], (string) $group['sgid']) as $event) {
                $name = (string) ($event['DS'] ?? '');

                if (! str_contains($name, ' - ')) {
                    continue;
                }

                [$eventHome, $eventAway] = array_map('trim', explode(' - ', $name, 2));

                if (! $this->teamMatches($eventHome, $home) || ! $this->teamMatches($eventAway, $away)) {
                    continue;
                }

                $eventKickoff = Carbon::parse((string) ($event['STARTDATE'] ?? ''), 'Africa/Lagos');

                if ($eventKickoff->diffInHours($kickoff) <= 6) {
                    return $event;
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, array{gid: int|string, sgid: int|string, name: string}>
     */
    private function groupsFor(string $date, string $leagueName, string $leagueCountry = ''): array
    {
        $groups = $this->sportsGroups();
        $wanted = $this->normalise($leagueName);
        $target = Carbon::parse($date);
        $matches = [];

        foreach ($groups as $group) {
            $name = (string) ($group['name'] ?? '');
            $groupDate = (string) ($group['date'] ?? '');
            $country = (string) ($group['country'] ?? '');

            if ($name === '' || $groupDate === '') {
                continue;
            }

            $nameKey = str_replace(' ', '', $this->normalise($name));
            $wantedKey = str_replace(' ', '', $wanted);

            $sameName = $wanted !== '' && (
                $this->normalise($name) === $wanted
                || $nameKey === $wantedKey
                || str_contains($nameKey, $wantedKey)
                || str_contains($wantedKey, $nameKey)
            );

            if (! $sameName) {
                continue;
            }

            if ($leagueCountry !== '' && $country !== '' && $this->normalise($country) !== $this->normalise($leagueCountry)) {
                continue;
            }

            $distance = abs(Carbon::parse($groupDate)->startOfDay()->diffInDays($target->copy()->startOfDay()));

            if ($distance <= 120) {
                $matches[] = $group + ['distance' => $distance];
            }
        }

        usort($matches, fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);

        return $matches;
    }

    /**
     * @return array<int, array{gid: int|string, sgid: int|string, name: string, date: string}>
     */
    private function sportsGroups(): array
    {
        return Cache::remember('bet9ja:groups', now()->addMinutes(15), function (): array {
            $payload = $this->requestJson(self::PALIMPSEST.'/GetSports', [
                'DISP' => 0,
                'v_cache_version' => self::CACHE_VERSION,
            ]);

            $sports = data_get($payload, 'D.PAL', []);
            $groups = [];

            if (! is_array($sports) || $sports === []) {
                throw new BookmakerUnavailable('Bet9ja returned no competition list.');
            }

            foreach ($sports as $sport) {
                foreach ((array) data_get($sport, 'SG', []) as $sgid => $sg) {
                    foreach ((array) data_get($sg, 'G', []) as $gid => $group) {
                        $name = data_get($group, 'G_DESC');
                        $date = data_get($group, 'D');

                        if (blank($name) || blank($date)) {
                            continue;
                        }

                        $groups[] = [
                            'gid' => $gid,
                            'sgid' => $sgid,
                            'name' => (string) $name,
                            'date' => (string) $date,
                            'country' => (string) data_get($sg, 'SG_DESC', ''),
                        ];
                    }
                }
            }

            return $groups;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function eventsFor(string $groupId, string $sgid): array
    {
        $cacheKey = 'bet9ja:group:'.$groupId;

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $payload = $this->requestJson(self::PALIMPSEST.'/GetEventsInGroup', [
            'GROUPID' => $groupId,
            'SGID' => $sgid,
            'SID' => 1,
            'MKEY' => 1,
            'v_cache_version' => self::CACHE_VERSION,
        ]);

        $events = data_get($payload, 'D.E', []);
        $events = is_array($events) ? array_values(array_filter($events, 'is_array')) : [];

        // Never cache an empty result caused by a provider error. A genuinely
        // empty group is still cached; requestJson() throws before we get here
        // when Bet9ja refuses the request.
        Cache::put($cacheKey, $events, now()->addMinutes(10));

        return $events;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function eventDetail(int $eventId): ?array
    {
        if ($eventId <= 0) {
            return null;
        }

        return Cache::remember('bet9ja:event:'.$eventId, now()->addMinutes(20), function () use ($eventId): ?array {
            $payload = $this->requestJson(self::PALIMPSEST.'/GetEvent', [
                'EVENTID' => $eventId,
                'v_cache_version' => self::CACHE_VERSION,
            ]);

            $event = data_get($payload, 'D');

            return is_array($event) && isset($event['O']) ? $event : null;
        });
    }

    private function verifies(string $code): ?bool
    {
        try {
            $payload = $this->requestJson(self::COUPON.'/GetBookABetCouponV2', [
                'couponCode' => $code,
                'v_cache_version' => self::CACHE_VERSION,
            ]);

            return data_get($payload, 'R') === 'OK';
        } catch (BookmakerRateLimited|BookmakerUnavailable $exception) {
            Log::warning('Bet9ja code verification was unavailable', ['error' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * Read a JSON endpoint, retrying the short bursts Bet9ja's edge blocks.
     *
     * Bet9ja sits behind a WAF that rejects requests which do not look like a
     * real browser fetch. The browser headers below are required; without the
     * language and Sec-Fetch headers every call returns a 403 HTML page, which
     * used to look like "no fixtures listed".
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function requestJson(string $url, array $query = []): array
    {
        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                $response = Http::withHeaders($this->headers())
                    ->withOptions(['version' => '2.0'])
                    ->connectTimeout(8)
                    ->timeout(25)
                    ->get($url, $query);
            } catch (Throwable $exception) {
                if ($attempts >= 3) {
                    throw new BookmakerUnavailable('Bet9ja request failed: '.$exception->getMessage(), previous: $exception);
                }

                Sleep::usleep(250_000 * $attempts);

                continue;
            }

            $status = $response->status();

            if ($status === 403 || $status === 429 || $status >= 500) {
                if ($attempts >= 3) {
                    throw $status === 403 || $status === 429
                        ? new BookmakerRateLimited('Bet9ja rejected the request with HTTP '.$status.'.')
                        : new BookmakerUnavailable('Bet9ja returned HTTP '.$status.'.');
                }

                Sleep::usleep(250_000 * $attempts);

                continue;
            }

            if (! $response->successful()) {
                throw new BookmakerUnavailable('Bet9ja returned HTTP '.$status.'.');
            }

            $payload = $response->json();

            if (! is_array($payload)) {
                throw new BookmakerUnavailable('Bet9ja returned an unreadable response.');
            }

            return $payload;
        }
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Accept' => 'application/json, text/plain, */*',
            'Accept-Encoding' => 'gzip, deflate, br',
            'Accept-Language' => 'en-GB,en;q=0.9',
            'User-Agent' => self::USER_AGENT,
            'Origin' => 'https://sports.bet9ja.com',
            'Referer' => 'https://sports.bet9ja.com/',
            'sec-ch-ua' => '"Chromium";v="122", "Not(A:Brand";v="24"',
            'sec-ch-ua-mobile' => '?0',
            'sec-ch-ua-platform' => '"Windows"',
            'Sec-Fetch-Dest' => 'empty',
            'Sec-Fetch-Mode' => 'cors',
            'Sec-Fetch-Site' => 'same-origin',
        ];
    }

    private function teamMatches(string $feed, string $ours): bool
    {
        return TeamNameMatcher::matches($feed, $ours);
    }

    private function normalise(string $value): string
    {
        $value = Str::ascii($value);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }
}
