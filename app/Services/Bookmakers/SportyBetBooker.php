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
        'over_under_1_5' => ['market' => '18', 'line' => 1.5, 'outcomes' => ['over_1_5' => '12', 'under_1_5' => '13']],
        'over_under_2_5' => ['market' => '18', 'line' => 2.5, 'outcomes' => ['over_2_5' => '12', 'under_2_5' => '13']],
        'over_under_3_5' => ['market' => '18', 'line' => 3.5, 'outcomes' => ['over_3_5' => '12', 'under_3_5' => '13']],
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
        'Total Goals 1.5' => 'over_under_1_5',
        'Total Goals 2.5' => 'over_under_2_5',
        'Total Goals 3.5' => 'over_under_3_5',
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

            return BookingResult::failed(
                'SportyBet does not list '.$this->listWords($markets->all()).' — its coupons have no market there. '
                .'Create this slip with Bet9ja instead, or remove '.($markets->count() === 1 ? 'that market' : 'those markets').'. Nothing was created.',
                [],
                ['unsupported_markets' => $markets->all()],
            );
        }

        try {
            // One feed load covers every leg, even when the slip spans days.
            $feed = $this->events($this->hoursAhead($slip));

            $events = [];

            foreach ($slip->selections as $selection) {
                $event = $this->matchEvent(
                    $feed,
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
                    'SportyBet returned a code that could not be verified, so it was discarded. Use the manual transfer list instead.',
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

        foreach ([0.5, 1.5, 2.5, 3.5] as $line) {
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
            'option' => 1,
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
        $outcome = $market['outcomes'][$this->outcomeCode($selection) ?? ''] ?? null;

        if ($market === null || $outcome === null || ! $selection->kickoff_at || $event === null) {
            return null;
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

        foreach ($feed as $event) {
            if (! is_array($event) || ! isset($event['homeTeamName'], $event['awayTeamName'])) {
                continue;
            }

            if (! $this->teamMatches((string) $event['homeTeamName'], $home) || ! $this->teamMatches((string) $event['awayTeamName'], $away)) {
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
    private function events(int $hours): array
    {
        // Round up to whole days so nearby slips share one cached feed instead
        // of creating a new cache entry for every hour difference.
        $timeline = min(24 * 45, max(24, (int) (ceil($hours / 24) * 24)));
        $key = 'sportybet:feed:'.$timeline;

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $query = [
            'sportId' => 'sr:sport:1',
            'marketId' => self::SCAN_MARKET_IDS,
            'pageSize' => 100,
            'option' => 1,
            'timeline' => $timeline,
        ];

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
            Cache::put($key, $events, now()->addMinutes(30));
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
