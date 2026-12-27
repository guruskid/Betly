<?php

namespace App\Services\Bookmakers;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Models\Fixture;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates real BetKing booking codes.
 *
 * BetKing lets guests book a coupon: the site posts the selections to its own
 * public Book endpoint and returns a code that can be opened on BetKing. No
 * account or API key is involved. Every code is verified through the public
 * Booked endpoint before it is handed back, so Betly still never shows a code
 * that the bookmaker cannot resolve.
 */
class BetKingBooker
{
    private const BOOKING_STAKE = 150;

    private const API = 'https://www.betking.com/api/sports/v1/bet';

    private const FEED = 'https://sportsapicdn-desktop.betking.com/api/feeds/prematch/GetPagedEvents';

    private const EVENT_DETAIL = 'https://sportsapicdn-desktop.betking.com/api/feeds/prematch/event/en/0/';

    private const SETTINGS = 'https://sportsapicdn-desktop.betking.com/api/settings/globalvariables';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    /**
     * Our market code → BetKing odds type, goal line, and outcome names.
     *
     * @var array<string, array{type: int, line: ?float, names: array<string, string>}>
     */
    private const MARKETS = [
        'match_result' => ['type' => 110, 'line' => null, 'names' => ['home' => '1', 'draw' => 'X', 'away' => '2']],
        'double_chance' => ['type' => 146, 'line' => null, 'names' => [
            'home_or_draw' => '1X', 'home_or_away' => '12', 'draw_or_away' => 'X2',
        ]],
        'draw_no_bet' => ['type' => 147, 'line' => null, 'names' => ['home_dnb' => '1 DNB', 'away_dnb' => '2 DNB']],
        'btts' => ['type' => 302, 'line' => null, 'names' => ['yes' => 'GG', 'no' => 'NG']],
        'over_under_0_5' => ['type' => 160, 'line' => 0.5, 'names' => ['over_0_5' => 'Over', 'under_0_5' => 'Under']],
        'over_under_1_5' => ['type' => 160, 'line' => 1.5, 'names' => ['over_1_5' => 'Over', 'under_1_5' => 'Under']],
        'over_under_2_5' => ['type' => 160, 'line' => 2.5, 'names' => ['over_2_5' => 'Over', 'under_2_5' => 'Under']],
        'over_under_3_5' => ['type' => 160, 'line' => 3.5, 'names' => ['over_3_5' => 'Over', 'under_3_5' => 'Under']],
        'over_under_4_5' => ['type' => 160, 'line' => 4.5, 'names' => ['over_4_5' => 'Over', 'under_4_5' => 'Under']],
        'over_under_5_5' => ['type' => 160, 'line' => 5.5, 'names' => ['over_5_5' => 'Over', 'under_5_5' => 'Under']],
        'ht_result' => ['type' => 142, 'line' => null, 'names' => ['home' => '1 HT', 'draw' => 'X HT', 'away' => '2 HT']],
        'second_half_result' => ['type' => 9279, 'line' => null, 'names' => ['home' => 'Home', 'draw' => 'Draw', 'away' => 'Away']],
        'ht_double_chance' => ['type' => 9588, 'line' => null, 'names' => [
            'home_or_draw' => '1X', 'home_or_away' => '12', 'draw_or_away' => 'X2',
        ]],
        'second_half_double_chance' => ['type' => 10299, 'line' => null, 'names' => [
            'home_or_draw' => '1X', 'home_or_away' => '12', 'draw_or_away' => 'X2',
        ]],
        'ht_over_under_0_5' => ['type' => 161, 'line' => 0.5, 'names' => ['over_0_5' => 'Over', 'under_0_5' => 'Under']],
        'ht_over_under_1_5' => ['type' => 161, 'line' => 1.5, 'names' => ['over_1_5' => 'Over', 'under_1_5' => 'Under']],
        'ht_over_under_2_5' => ['type' => 161, 'line' => 2.5, 'names' => ['over_2_5' => 'Over', 'under_2_5' => 'Under']],
        'home_clean_sheet' => ['type' => 10287, 'line' => null, 'names' => ['yes' => 'Yes', 'no' => 'No']],
        'home_win_either_half' => ['type' => 628, 'line' => null, 'names' => ['yes' => 'Yes', 'no' => 'No']],
        'away_win_either_half' => ['type' => 627, 'line' => null, 'names' => ['yes' => 'Yes', 'no' => 'No']],
        'home_win_to_nil' => ['type' => 9643, 'line' => null, 'names' => ['yes' => 'Yes', 'no' => 'No']],
        'away_win_to_nil' => ['type' => 9644, 'line' => null, 'names' => ['yes' => 'Yes', 'no' => 'No']],
        'highest_scoring_half' => ['type' => 2001, 'line' => null, 'names' => [
            'first_half' => 'First Half', 'second_half' => 'Second Half', 'tie' => 'Equals',
        ]],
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
        'Home Team to Win to Nil' => 'home_win_to_nil',
        'Away Team to Win to Nil' => 'away_win_to_nil',
        'Highest Scoring Half' => 'highest_scoring_half',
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
            fn (BettingSlipSelection $selection): bool => ! isset(self::MARKETS[$this->marketCode($selection) ?? '']),
        );

        if ($unsupported) {
            return BookingResult::failed('BetKing codes are only generated for 1X2, Double Chance, Draw No Bet, Both Teams To Score, the 0.5/1.5/2.5/3.5 goal lines and half-time goal lines. This slip includes another market.');
        }

        try {
            $this->warmFeeds(
                $slip->selections
                    ->map(fn (BettingSlipSelection $selection): ?string => $selection->kickoff_at?->copy()->setTimezone('Africa/Lagos')->toDateString())
                    ->filter()
                    ->values()
                    ->all(),
            );

            $odds = [];

            foreach ($slip->selections as $selection) {
                $odd = $this->findOdd($selection);

                if (! $odd) {
                    $event = $selection->fixture && $selection->fixture->homeTeam && $selection->fixture->awayTeam
                        ? $this->findEvent(
                            (string) $selection->home_team_name,
                            (string) $selection->away_team_name,
                            $selection->kickoff_at,
                        )
                        : null;

                    if ($event) {
                        return BookingResult::failed(
                            'BetKing is not offering '.$selection->outcome_label.' for '
                            .$selection->home_team_name.' vs '.$selection->away_team_name.'. '
                            .'The match is listed, but that exact market/line is not available right now. '
                            .'Nothing was created.',
                        );
                    }

                    return BookingResult::failed(
                        'BetKing does not currently list '.$selection->home_team_name.' vs '.$selection->away_team_name.' ('.$selection->outcome_label.'). '
                        .'BetKing usually lists a match only a few weeks before kick-off, so try again closer to the date. '
                        .'Nothing was created.',
                    );
                }

                $odds[] = $odd;
            }

            $payload = $this->payload($odds, self::BOOKING_STAKE);

            $response = Http::withHeaders($this->headers())
                ->connectTimeout(10)
                ->timeout(35)
                ->post(self::API.'/Book/'.(int) (microtime(true) * 1000), $payload);

            $body = $response->json() ?? [];
            $code = $body['BookedCouponCode'] ?? null;

            if (! $response->successful() || ! is_string($code) || $code === '') {
                Log::warning('BetKing booking was rejected', [
                    'status' => $response->status(),
                    'response' => Str::limit($response->body(), 500),
                ]);

                return BookingResult::failed(
                    'BetKing rejected the coupon (status '.($body['ResponseStatus'] ?? $response->status()).'). No code was created.',
                    [],
                    ['status' => $body['ResponseStatus'] ?? null],
                );
            }

            // Never present a code the bookmaker itself cannot resolve.
            $verification = $this->verifies($code, $odds);

            if ($verification === null) {
                return BookingResult::failed(
                    'BetKing created a code but the verification service is busy right now, so it was not stored. Wait a minute and try again.',
                    [],
                    ['code' => $code],
                );
            }

            if ($verification['status'] !== 'verified') {
                if ($verification['status'] === 'incomplete') {
                    $missing = $verification['missing'] !== []
                        ? ': '.implode(', ', $verification['missing'])
                        : '';
                    $response = [
                        'code' => $code,
                        'available' => $verification['available'],
                        'expected' => $verification['expected'],
                    ];
                } else {
                    $missing = '';
                    $response = ['code' => $code];
                }

                return BookingResult::failed(
                    'BetKing is still settling the odds for this coupon'.$missing.'. '
                    .'Wait a moment and generate the code again. No incomplete code was stored.',
                    [],
                    $response,
                );
            }

            return new BookingResult(
                BookingCodeStatus::Confirmed,
                $code,
                'BetKing confirmed the code. Open the BetKing betslip and load it to stake.',
                [],
                ['status' => 1],
            );
        } catch (BookmakerRateLimited) {
            Log::warning('BetKing rate limited a booking attempt');

            return BookingResult::failed(
                'BetKing is limiting code requests right now. Please wait a minute and try again. Nothing was created.',
            );
        } catch (BookmakerUnavailable $exception) {
            Log::warning('BetKing booking was unavailable', ['error' => $exception->getMessage()]);

            return BookingResult::failed(
                'BetKing could not be reached or did not answer correctly. This is temporary, so wait a minute and try again. Nothing was created.',
            );
        } catch (Throwable $exception) {
            Log::warning('BetKing booking failed', ['error' => $exception->getMessage()]);

            return BookingResult::failed('BetKing could not be reached or did not respond in time. No confirmed code was returned; check BetKing before retrying.');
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

    public function supports(BettingSlip $slip): bool
    {
        $slip->loadMissing('selections.prediction.market');

        return $slip->selections->isNotEmpty()
            && $slip->selections->every(
                fn (BettingSlipSelection $selection): bool => isset(self::MARKETS[$this->marketCode($selection) ?? '']),
            );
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
     * @return array<string, mixed>|null
     */
    private function findOdd(BettingSlipSelection $selection): ?array
    {
        $market = self::MARKETS[$this->marketCode($selection) ?? ''] ?? null;
        $outcome = $market['names'][$this->outcomeCode($selection) ?? ''] ?? null;

        if ($outcome === null || ! $selection->fixture) {
            return null;
        }

        $event = $this->findEvent(
            (string) $selection->home_team_name,
            (string) $selection->away_team_name,
            $selection->kickoff_at,
        );

        if (! $event) {
            return null;
        }

        $odd = $this->findOddInCollections($event['OddsCollection'] ?? [], $market, $outcome);

        if ($odd !== null) {
            return $this->oddPayload($event, $odd['collection'], $odd['odd']);
        }

        // The listing feed only carries the main markets. First-half goal
        // totals and other deeper markets live on the event-detail feed,
        // split across one area block per market family.
        $detailCollections = $this->eventDetailCollections((int) ($event['ItemID'] ?? 0));

        if ($detailCollections === []) {
            return null;
        }

        $odd = $this->findOddInCollections($detailCollections, $market, $outcome);

        return $odd !== null ? $this->oddPayload($event, $odd['collection'], $odd['odd']) : null;
    }

    /**
     * @param  array<int, mixed>  $collections
     * @param  array{type: int, line: ?float, names: array<string, string>}  $market
     * @return array{collection: array<string, mixed>, odd: array<string, mixed>}|null
     */
    private function findOddInCollections(array $collections, array $market, string $outcome): ?array
    {
        foreach ($collections as $collection) {
            if (! is_array($collection)
                || (int) ($collection['OddsType']['OddsTypeID'] ?? 0) !== $market['type']) {
                continue;
            }

            if ($market['line'] !== null && abs((float) ($collection['SpecialBetValue'] ?? 0) - $market['line']) > 0.001) {
                continue;
            }

            foreach ((array) ($collection['MatchOdds'] ?? []) as $odd) {
                if (is_array($odd) && ($odd['OddAttribute']['OddName'] ?? null) === $outcome) {
                    return ['collection' => $collection, 'odd' => $odd];
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function eventDetailCollections(int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        return Cache::remember(
            'betking:event-detail:'.$itemId,
            now()->addMinutes(20),
            function () use ($itemId): array {
                try {
                    $response = Http::withHeaders([
                        'Accept' => 'application/json',
                        'Accept-Encoding' => 'gzip',
                        'User-Agent' => self::USER_AGENT,
                    ])
                        ->connectTimeout(8)
                        ->timeout(30)
                        ->get(self::EVENT_DETAIL.$itemId.'/0');

                    if (! $response->successful()) {
                        return [];
                    }

                    $payload = $response->json();

                    if (! is_array($payload)) {
                        return [];
                    }

                    return $this->extractEventDetailCollections($payload, $itemId);
                } catch (Throwable $exception) {
                    Log::warning('BetKing event detail could not be loaded', [
                        'item_id' => $itemId,
                        'error' => $exception->getMessage(),
                    ]);
                }

                return [];
            },
        );
    }

    /**
     * Goal-line prices for an upcoming fixture, used to verify that a market
     * is actually playable before Betly publishes it.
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
            $event = $this->findEvent(
                $fixture->homeTeam->name,
                $fixture->awayTeam->name,
                $fixture->kickoff_at,
            );
        } catch (Throwable) {
            return null;
        }

        if (! $event) {
            return null;
        }

        return $this->marketOddsFromEvent($event);
    }

    /**
     * Bulk crawl BetKing event details for many fixtures in parallel batches.
     * The CDN serves gzipped event details (~35 KB each), making complete
     * market snapshots practical for a whole card.
     *
     * @param  Collection<int, Fixture>  $fixtures
     * @return array<int, array<string, mixed>|null>
     */
    public function marketOddsForFixtures(Collection $fixtures): array
    {
        $results = [];
        $fixtures->each(fn (Fixture $fixture) => $fixture->loadMissing(['homeTeam', 'awayTeam']));

        $dates = $fixtures
            ->filter(fn (Fixture $fixture): bool => $fixture->homeTeam && $fixture->awayTeam && $fixture->kickoff_at)
            ->map(fn (Fixture $fixture): string => $fixture->kickoff_at->copy()->setTimezone('Africa/Lagos')->toDateString())
            ->unique()
            ->values()
            ->all();

        if ($dates !== []) {
            try {
                $this->warmFeeds($dates);
            } catch (Throwable $exception) {
                Log::warning('BetKing bulk feeds could not be loaded', [
                    'error' => $exception->getMessage(),
                ]);

                return $results;
            }
        }

        $events = [];
        $itemIds = [];

        foreach ($fixtures as $fixture) {
            if (! $fixture->homeTeam || ! $fixture->awayTeam || ! $fixture->kickoff_at) {
                continue;
            }

            try {
                $event = $this->findEvent(
                    $fixture->homeTeam->name,
                    $fixture->awayTeam->name,
                    $fixture->kickoff_at,
                );
            } catch (Throwable) {
                $event = null;
            }

            if (! $event) {
                $results[$fixture->id] = null;

                continue;
            }

            $events[$fixture->id] = $event;

            if ((int) ($event['ItemID'] ?? 0) > 0) {
                $itemIds[(int) $event['ItemID']] = (int) $event['ItemID'];
            }
        }

        $this->preloadEventDetailCollections(array_values($itemIds));

        foreach ($events as $fixtureId => $event) {
            $fixture = $fixtures->firstWhere('id', $fixtureId);

            if ($fixture) {
                $itemId = (int) ($event['ItemID'] ?? 0);
                $detailCollections = $itemId > 0
                    ? Cache::get('betking:event-detail:'.$itemId, [])
                    : [];

                $results[$fixtureId] = $this->marketOddsFromEvent(
                    $event,
                    is_array($detailCollections) ? $detailCollections : [],
                );
            }
        }

        return $results;
    }

    /**
     * @param  array<int, int>  $itemIds
     */
    private function preloadEventDetailCollections(array $itemIds): void
    {
        $missing = array_values(array_filter(
            array_unique($itemIds),
            fn (int $itemId): bool => $itemId > 0 && ! Cache::has('betking:event-detail:'.$itemId),
        ));

        foreach (array_chunk($missing, 6) as $batch) {
            $responses = Http::pool(function ($pool) use ($batch): array {
                return array_map(
                    fn (int $itemId) => $pool->as((string) $itemId)
                        ->withHeaders([
                            'Accept' => 'application/json',
                            'Accept-Encoding' => 'gzip',
                            'User-Agent' => self::USER_AGENT,
                        ])
                        ->connectTimeout(8)
                        ->timeout(30)
                        ->get(self::EVENT_DETAIL.$itemId.'/0'),
                    $batch,
                );
            });

            foreach ($batch as $itemId) {
                $response = $responses[(string) $itemId] ?? null;

                if (! $response instanceof Response || ! $response->successful()) {
                    continue;
                }

                $payload = $response->json();

                if (! is_array($payload)) {
                    continue;
                }

                $collections = $this->extractEventDetailCollections($payload, $itemId);
                Cache::put('betking:event-detail:'.$itemId, $collections, now()->addMinutes(20));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function extractEventDetailCollections(array $payload, int $itemId): array
    {
        $collections = [];

        foreach ((array) ($payload['AreaMatches'] ?? []) as $areaMatch) {
            foreach ((array) ($areaMatch['Items'] ?? []) as $item) {
                if (! is_array($item) || (int) ($item['ItemID'] ?? 0) !== $itemId) {
                    continue;
                }

                foreach ((array) ($item['OddsCollection'] ?? []) as $collection) {
                    if (is_array($collection)) {
                        $collections[] = $collection;
                    }
                }
            }
        }

        return $collections;
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<int, mixed>|null  $detailCollections
     * @return array<string, mixed>
     */
    private function marketOddsFromEvent(array $event, ?array $detailCollections = null): array
    {
        $lines = [];

        foreach ([0.5, 1.5, 2.5, 3.5, 4.5, 5.5] as $line) {
            $key = str_replace('.', '_', (string) $line);
            $lines['over_'.$key] = null;
            $lines['under_'.$key] = null;
        }

        $markets = [];
        $collections = (array) ($event['OddsCollection'] ?? []);
        $detailCollections ??= $this->eventDetailCollections((int) ($event['ItemID'] ?? 0));

        if ($detailCollections !== []) {
            $collections = array_merge($collections, $detailCollections);
        }

        foreach (self::MARKETS as $marketCode => $market) {
            $prices = [];

            foreach ($collections as $collection) {
                if ((int) ($collection['OddsType']['OddsTypeID'] ?? 0) !== $market['type']) {
                    continue;
                }

                if ($market['line'] !== null && abs((float) ($collection['SpecialBetValue'] ?? 0) - $market['line']) > 0.001) {
                    continue;
                }

                foreach (($collection['MatchOdds'] ?? []) as $odd) {
                    $name = (string) ($odd['OddAttribute']['OddName'] ?? '');
                    $value = $odd['Outcome']['OddOutcome'] ?? $odd['OddValue'] ?? null;

                    if (! is_numeric($value)) {
                        continue;
                    }

                    foreach ($market['names'] as $outcomeCode => $expectedName) {
                        if ($name !== $expectedName) {
                            continue;
                        }

                        $prices[$outcomeCode] = (float) $value;
                        $lineKey = str_replace('.', '_', (string) $market['line']);

                        if ($market['line'] !== null && $name === 'Over' && array_key_exists('over_'.$lineKey, $lines)) {
                            $lines['over_'.$lineKey] = (float) $value;
                        } elseif ($market['line'] !== null && $name === 'Under' && array_key_exists('under_'.$lineKey, $lines)) {
                            $lines['under_'.$lineKey] = (float) $value;
                        }
                    }
                }
            }

            if ($prices !== []) {
                $markets[$marketCode] = $prices;
            }
        }

        return [
            'source' => 'betking',
            ...$lines,
            'markets' => $markets,
            'markets_complete' => $detailCollections !== [],
        ];
    }

    /**
     * Pre-fetch feeds so a user's first code generation is fast.
     *
     * @param  array<int, string>  $dates
     */
    public function warm(array $dates): int
    {
        $this->warmFeeds($dates);

        return count(array_filter($dates, fn (string $date): bool => Cache::has('betking:feed:'.$date)));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findEvent(string $home, string $away, ?Carbon $kickoff): ?array
    {
        if (! $kickoff) {
            return null;
        }

        $date = $kickoff->copy()->setTimezone('Africa/Lagos')->toDateString();

        foreach ($this->events($date) as $event) {
            $name = (string) ($event['ItemName'] ?? '');

            if (! str_contains($name, ' - ')) {
                continue;
            }

            [$eventHome, $eventAway] = array_map('trim', explode(' - ', $name, 2));

            if ($this->teamMatches($eventHome, $home) && $this->teamMatches($eventAway, $away)) {
                return $event;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function events(string $date): array
    {
        $cached = Cache::get('betking:feed:'.$date);

        if (is_array($cached)) {
            return $cached;
        }

        $this->warmFeeds([$date]);

        $cached = Cache::get('betking:feed:'.$date);

        return is_array($cached) ? $cached : [];
    }

    /**
     * Fetch each match date once, in parallel: a single day's feed is ~2.4 MB,
     * and a slip can span several dates. Sequential downloads made the first
     * request take over a minute.
     *
     * @param  array<int, string>  $dates
     */
    private function warmFeeds(array $dates): void
    {
        $missing = array_values(array_filter(
            array_unique($dates),
            fn (string $date): bool => ! Cache::has('betking:feed:'.$date),
        ));

        if ($missing === []) {
            return;
        }

        $responses = Http::pool(function ($pool) use ($missing): array {
            return array_map(
                fn (string $date) => $pool->as($date)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'Accept-Encoding' => 'gzip',
                        'User-Agent' => self::USER_AGENT,
                    ])
                    ->connectTimeout(8)
                    ->timeout(30)
                    ->get(self::FEED.'/en/'.$date.'/0/0/1/0/500'),
                $missing,
            );
        });

        foreach ($missing as $date) {
            $response = $responses[$date] ?? null;

            if (! $response instanceof Response || ! $response->successful()) {
                // Do not silently treat a blocked or throttled feed as "no
                // fixtures": retry that day individually with backoff.
                $payload = $this->fetchFeedPage($date);
            } else {
                $payload = $response->json() ?? [];
            }

            if (! is_array($payload) || $payload === []) {
                throw new BookmakerUnavailable('BetKing returned an unreadable feed for '.$date.'.');
            }

            $items = $payload['AreaMatches'][0]['Items'] ?? [];
            $events = is_array($items) ? array_values(array_filter($items, 'is_array')) : [];

            // Very busy days can exceed one page; top up sequentially.
            $total = (int) ($payload['TotalNoOfItems'] ?? 0);

            if ($total > count($events)) {
                $events = $this->morePages($date, $events, $total);
            }

            Cache::put('betking:feed:'.$date, $events, now()->addMinutes(30));
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array<int, array<string, mixed>>
     */
    private function morePages(string $date, array $events, int $total): array
    {
        $skip = count($events);

        while ($total > $skip) {
            $payload = $this->fetchFeedPage($date, $skip);
            $items = $payload['AreaMatches'][0]['Items'] ?? [];

            if (! is_array($items) || $items === []) {
                break;
            }

            foreach ($items as $item) {
                if (is_array($item)) {
                    $events[] = $item;
                }
            }

            $skip += count($items);
        }

        return $events;
    }

    /**
     * Fetch one feed page and retry the transient blocks BetKing applies to
     * bursts from one address.
     *
     * @return array<string, mixed>
     */
    private function fetchFeedPage(string $date, int $skip = 0): array
    {
        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/json',
                    'Accept-Encoding' => 'gzip',
                    'User-Agent' => self::USER_AGENT,
                ])
                    ->connectTimeout(8)
                    ->timeout(30)
                    ->get(self::FEED.'/en/'.$date.'/0/0/1/'.$skip.'/500');
            } catch (Throwable $exception) {
                if ($attempts >= 3) {
                    throw new BookmakerUnavailable('BetKing feed request failed: '.$exception->getMessage(), previous: $exception);
                }

                Sleep::usleep(250_000 * $attempts);

                continue;
            }

            $status = $response->status();

            if ($status === 403 || $status === 429 || $status >= 500) {
                if ($attempts >= 3) {
                    throw $status === 403 || $status === 429
                        ? new BookmakerRateLimited('BetKing rejected the feed request with HTTP '.$status.'.')
                        : new BookmakerUnavailable('BetKing returned HTTP '.$status.' for its feed.');
                }

                Sleep::usleep(250_000 * $attempts);

                continue;
            }

            if (! $response->successful()) {
                throw new BookmakerUnavailable('BetKing returned HTTP '.$status.' for its feed.');
            }

            $payload = $response->json();

            if (! is_array($payload)) {
                throw new BookmakerUnavailable('BetKing returned an unreadable feed.');
            }

            return $payload;
        }
    }

    private function teamMatches(string $betKing, string $ours): bool
    {
        return TeamNameMatcher::matches($betKing, $ours);
    }

    private function normalise(string $value): string
    {
        $value = Str::ascii($value);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';
        $value = preg_replace('/\b(fc|afc|cf|sc|ac|bc|sv|sk|utd|united|town|city|club)\b/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $collection
     * @param  array<string, mixed>  $odd
     * @return array<string, mixed>
     */
    private function oddPayload(array $event, array $collection, array $odd): array
    {
        $date = Carbon::parse((string) $event['ItemDate'])->utc();

        return [
            'Fixed' => false,
            'IDSport' => 1,
            'SportName' => 'Football',
            'EventId' => $event['CategoryId'],
            'EventName' => $event['CategoryName'],
            'TournamentId' => $event['TournamentId'],
            'TournamentName' => $event['TournamentName'],
            'MatchId' => $event['ItemID'],
            'MatchName' => $event['ItemName'],
            'EventDate' => $date->format('Y-m-d\TH:i:s.000\Z'),
            'SelectionId' => $odd['MatchOddsID'],
            'IDSelectionType' => 2,
            'MarketId' => $collection['OddCollectionID'],
            'MarketTypeId' => $collection['OddsType']['OddsTypeID'],
            'MarketName' => $collection['OddsType']['OddsTypeName'],
            'SelectionName' => $odd['OddAttribute']['OddName'],
            'OddValue' => $odd['Outcome']['OddOutcome'],
            'UnboostedOddValue' => $odd['Outcome']['UnboostedOddValue'] ?? null,
            'SmartCode' => $event['SmartBetCode'],
            'EventCategory' => $event['EventCategory'],
            'IDGroup' => 0,
            'GamePlay' => 1,
            'IncompatibleEvents' => null,
            'CompatibleMarkets' => null,
            'CompatibilityLevel' => 0,
            'AllowFixed' => true,
            'Banker' => 'No',
            'DataBanker' => 'Sí',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $odds
     * @return array<string, mixed>
     */
    private function payload(array $odds, int $stake): array
    {
        $total = array_reduce($odds, fn (float $carry, array $odd): float => $carry * (float) $odd['OddValue'], 1.0);
        $total = round($total, 5);
        $win = round($stake * $total, 2);
        $count = count($odds);

        $grouping = fn (bool $checked, int $grouping, int $combinations): array => [
            'MinWin' => $checked ? $win : 0,
            'MinWinNet' => $checked ? $win : 0,
            'NetStakeMinWin' => $checked ? $win : 0,
            'MaxWin' => $checked ? $win : 0,
            'MaxWinNet' => $checked ? $win : 0,
            'NetStakeMaxWin' => $checked ? $win : 0,
            'MinBonus' => 0,
            'MaxBonus' => 0,
            'Grouping' => $grouping,
            'Combinations' => $combinations,
            'Stake' => $checked ? $stake : -1,
            'NetStake' => $checked ? $stake : 0,
            'IsChecked' => $checked,
            'ShowStake' => $checked ? $stake : '',
        ];

        $selected = $grouping(true, $count, 1);

        $allGroupings = [];

        for ($groupingSize = 1; $groupingSize <= $count; $groupingSize++) {
            $allGroupings[] = $grouping($groupingSize === $count, $groupingSize, $this->combinations($count, $groupingSize));
        }

        return [
            'IsClientSideCoupon' => true,
            'CurrencyId' => 16,
            'TaxPercentage' => 0,
            'Stake' => $stake,
            'StakeGross' => $stake,
            'Odds' => $odds,
            'Groupings' => [$selected + ['MinPercentageBonus' => 0, 'MaxPercentageBonus' => 0]],
            'PossibleMissingGroupings' => $count > 1 ? [['Grouping' => 1, 'Combinations' => $count]] : [],
            'Language' => 'en',
            'CouponTypeId' => $count > 1 ? 2 : 1,
            'TotalCombinations' => 1,
            'MinWin' => $win,
            'NetStakeMinWin' => $win,
            'MaxWin' => $win,
            'NetStakeMaxWin' => $win,
            'MinBonus' => 0,
            'MaxBonus' => 0,
            'MinPercentageBonus' => 0,
            'MaxPercentageBonus' => 0,
            'MinOdd' => round($total, 2),
            'MaxOdd' => round($total, 2),
            'Tax' => 0,
            'StakeTaxed' => 0,
            'TotalOdds' => $total,
            'TurnoverTax' => 0,
            'MinWinNet' => $win,
            'MinWithholdingTax' => 0,
            'MaxWinNet' => $win,
            'MaxWithholdingTax' => 0,
            'CurrentEvalMotivation' => 0,
            'HasLive' => false,
            'IsLive' => false,
            'CouponType' => $count > 1 ? 'Multiple' : 'Single',
            'AllGroupings' => $allGroupings,
            'ConfirmedGroupings' => [$selected],
            'GroupingsStatus' => 'none',
            'StakeGrossValue' => $stake,
            'IsModifyOdds' => true,
            'IsStakeReduction' => false,
            'IsAllowTransfer' => false,
            'IsLoggedIn' => false,
            'UseGroupsStake' => false,
            'BetCouponGlobalVariable' => $this->globalVariables(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function globalVariables(): array
    {
        return Cache::remember('betking:global-variables', now()->addHour(), function (): array {
            $response = Http::withHeaders(['Accept' => 'application/json', 'User-Agent' => self::USER_AGENT])
                ->connectTimeout(5)
                ->timeout(15)
                ->get(self::SETTINGS);

            return $response->successful() ? ($response->json() ?? []) : [];
        });
    }

    private function combinations(int $n, int $k): int
    {
        $result = 1;

        for ($i = 1; $i <= $k; $i++) {
            $result = intdiv($result * ($n - $k + $i), $i);
        }

        return $result;
    }

    /**
     * Verify that the returned code resolves with every requested selection.
     *
     * BetKing briefly returns ResponseStatus 404 while a newly created coupon
     * settles after an odds update, then resolves it with all selections. We
     * retry those transient partial states before discarding the code.
     *
     * @param  array<int, array<string, mixed>>  $expectedOdds
     * @return array{status: string, available: int, expected: int, missing: array<int, string>}|null
     */
    private function verifies(string $code, array $expectedOdds = []): ?array
    {
        $expectedCount = max(1, count($expectedOdds));
        $expectedKeys = $this->selectionKeys($expectedOdds);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            try {
                $response = Http::withHeaders(['Accept' => 'application/json', 'User-Agent' => self::USER_AGENT])
                    ->connectTimeout(10)
                    ->timeout(30)
                    ->get(self::API.'/Booked/'.rawurlencode($code).'/en');
            } catch (Throwable) {
                if ($attempt < 4) {
                    Sleep::usleep(500_000 * $attempt);

                    continue;
                }

                return null;
            }

            if (! $response->successful()) {
                // A readable negative answer means the code is not valid; there
                // is no point retrying that.
                if ($response->status() < 500 && ! in_array($response->status(), [403, 429], true)) {
                    Log::warning('BetKing code verification rejected', [
                        'code' => $code,
                        'status' => $response->status(),
                        'response' => Str::limit($response->body(), 500),
                    ]);

                    return [
                        'status' => 'invalid',
                        'available' => 0,
                        'expected' => $expectedCount,
                        'missing' => [],
                    ];
                }

                if ($attempt < 4) {
                    Sleep::usleep(500_000 * $attempt);

                    continue;
                }

                return null;
            }

            $body = $response->json() ?? [];
            $responseStatus = (int) ($body['ResponseStatus'] ?? 0);
            $coupon = is_array($body['BookedCoupon'] ?? null) ? $body['BookedCoupon'] : [];
            $couponOdds = is_array($coupon['Odds'] ?? null) ? array_values($coupon['Odds']) : [];
            $available = count($couponOdds);
            $actualKeys = $this->selectionKeys($couponOdds);
            $canCompareSelections = $expectedKeys !== []
                && $actualKeys !== []
                && ! in_array('|', $expectedKeys, true)
                && ! in_array('|', $actualKeys, true);
            $missingKeys = $canCompareSelections ? array_values(array_diff($expectedKeys, $actualKeys)) : [];
            $complete = $responseStatus === 1
                && $available >= $expectedCount
                && $missingKeys === [];

            if ($complete) {
                return [
                    'status' => 'verified',
                    'available' => $available,
                    'expected' => $expectedCount,
                    'missing' => [],
                ];
            }

            $retryable = $responseStatus === 404
                || ($responseStatus === 1 && ($available < $expectedCount || $missingKeys !== []));

            if ($retryable && $attempt < 4) {
                Sleep::usleep(750_000 * $attempt);

                continue;
            }

            $missingLabels = [];

            if ($canCompareSelections) {
                foreach ($expectedOdds as $expected) {
                    $key = (string) ($expected['MatchId'] ?? '').'|'.(string) ($expected['MarketTypeId'] ?? '');

                    if (in_array($key, $missingKeys, true)) {
                        $missingLabels[] = trim(($expected['MatchName'] ?? 'Selection').' — '.($expected['MarketName'] ?? 'market'));
                    }
                }
            }

            Log::warning('BetKing code verification failed', [
                'code' => $code,
                'available' => $available,
                'expected' => $expectedCount,
                'response_status' => $responseStatus,
                'response' => Str::limit($response->body(), 500),
            ]);

            return [
                'status' => $available > 0 ? 'incomplete' : 'invalid',
                'available' => $available,
                'expected' => $expectedCount,
                'missing' => $missingLabels,
            ];
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $odds
     * @return array<int, string>
     */
    private function selectionKeys(array $odds): array
    {
        $keys = [];

        foreach ($odds as $odd) {
            if (! is_array($odd)) {
                continue;
            }

            $matchId = (string) ($odd['MatchId'] ?? '');
            $marketTypeId = (string) ($odd['MarketTypeId'] ?? '');
            $keys[] = $matchId !== '' && $marketTypeId !== '' ? $matchId.'|'.$marketTypeId : '|';
        }

        return $keys;
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Origin' => 'https://www.betking.com',
            'Referer' => 'https://www.betking.com/',
            'User-Agent' => self::USER_AGENT,
        ];
    }
}
