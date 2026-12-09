<?php

namespace App\Services\Bookmakers;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Services\Football\TeamNameKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
 */
class SportyBetBooker
{
    private const SHARE = 'https://www.sportybet.com/api/ng/orders/share';

    private const FEED = 'https://www.sportybet.com/api/ng/factsCenter/pcUpcomingEvents';

    private const EVENT = 'https://www.sportybet.com/api/ng/factsCenter/event';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    /**
     * The listing endpoint only needs one market per event to discover the
     * fixture; full market data is loaded per matched event on demand.
     */
    private const SCAN_MARKET_IDS = '1';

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

        if (! config('betly.sportybet_guest_booking', true)) {
            return BookingResult::failed('SportyBet code generation is currently disabled. Use the manual transfer list.');
        }

        if ($slip->selections->isEmpty()) {
            return BookingResult::failed('This slip has no selections.');
        }

        $unsupported = $slip->selections->first(
            fn (BettingSlipSelection $selection): bool => ! isset(self::MARKETS[$this->marketCode($selection) ?? '']),
        );

        if ($unsupported) {
            return BookingResult::failed('SportyBet codes are only generated for 1X2, Double Chance, Draw No Bet, Both Teams To Score and the 1.5/2.5/3.5 goal lines. This slip includes another market.');
        }

        try {
            $events = [];

            foreach ($slip->selections as $selection) {
                $event = $this->findEvent(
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

            // Load all matched events at once so a three-leg slip pays for one
            // round-trip instead of three.
            $this->warmDetails(array_map(
                fn (array $event): string => (string) $event['eventId'],
                $events,
            ));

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

            $response = Http::withHeaders($this->headers())
                ->connectTimeout(8)
                ->timeout(30)
                ->post(self::SHARE, ['selections' => $legs]);

            $body = $response->json() ?? [];
            $code = $body['data']['shareCode'] ?? null;

            if (! $response->successful() || (int) ($body['bizCode'] ?? 0) !== 10000 || ! is_string($code) || $code === '') {
                Log::warning('SportyBet booking was rejected', [
                    'status' => $response->status(),
                    'response' => Str::limit($response->body(), 500),
                ]);

                return BookingResult::failed(
                    'SportyBet rejected the coupon'.($body['message'] ?? '' ? ' ('.$body['message'].')' : '').'. No code was created.',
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
        } catch (Throwable $exception) {
            Log::warning('SportyBet booking failed', ['error' => $exception->getMessage()]);

            return BookingResult::failed('SportyBet could not be reached. No code was created.');
        }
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

    private function marketCode(BettingSlipSelection $selection): ?string
    {
        return $selection->prediction?->market?->code ?? self::MARKET_NAMES[$selection->market_name] ?? null;
    }

    private function outcomeCode(BettingSlipSelection $selection): ?string
    {
        return $selection->prediction?->outcome_code;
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

        $details = $this->details((string) $event['eventId']);

        if ($details === null) {
            return null;
        }

        $specifier = $market['line'] !== null ? 'total='.$market['line'] : null;

        $listed = collect($details['markets'] ?? [])->first(function (array $candidate) use ($market, $specifier): bool {
            if ((string) ($candidate['id'] ?? '') !== $market['market']) {
                return false;
            }

            return $specifier === null
                ? blank($candidate['specifier'] ?? null)
                : (string) ($candidate['specifier'] ?? '') === $specifier;
        });

        if (! $listed) {
            return null;
        }

        $active = collect($listed['outcomes'] ?? [])->contains(
            fn (array $candidate): bool => (string) ($candidate['id'] ?? '') === $outcome
                && (int) ($candidate['isActive'] ?? 1) === 1,
        );

        if (! $active) {
            return null;
        }

        return [
            'eventId' => (string) $event['eventId'],
            'marketId' => $market['market'],
            'specifier' => $specifier,
            'outcomeId' => $outcome,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findEvent(string $home, string $away, ?Carbon $kickoff): ?array
    {
        if (! $kickoff) {
            return null;
        }

        // SportyBet's timeline is measured in hours, and the feed only goes a
        // few weeks ahead; ask for the window that reaches the latest kick-off.
        $hours = max(1, (int) ceil(now()->diffInMinutes($kickoff->copy(), false) / 60) + 1);

        $best = null;
        $bestGap = null;

        foreach ($this->events(min($hours, 24 * 30)) as $event) {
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

    /**
     * @param  array<int, string>  $eventIds
     */
    private function warmDetails(array $eventIds): void
    {
        $missing = array_values(array_filter(
            array_unique($eventIds),
            fn (string $eventId): bool => $eventId !== '' && ! Cache::has('sportybet:event:'.$eventId),
        ));

        if ($missing === []) {
            return;
        }

        $responses = Http::pool(function ($pool) use ($missing): array {
            $requests = [];

            foreach ($missing as $eventId) {
                $requests[] = $pool->as($eventId)
                    ->withHeaders($this->headers())
                    ->connectTimeout(8)
                    ->timeout(25)
                    ->get(self::EVENT, ['eventId' => $eventId]);
            }

            return $requests;
        });

        foreach ($responses as $eventId => $response) {
            if (! is_object($response) || ! method_exists($response, 'successful') || ! $response->successful()) {
                continue;
            }

            $event = $response->json('data');

            if (is_array($event) && isset($event['markets'])) {
                Cache::put('sportybet:event:'.$eventId, $event, now()->addMinutes(30));
            }
        }
    }

    /**
     * Full market list for one event, cached because it is only fetched for
     * selections that actually matched a fixture.
     *
     * @return array<string, mixed>|null
     */
    private function details(string $eventId): ?array
    {
        $cached = Cache::get('sportybet:event:'.$eventId);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::withHeaders($this->headers())
                ->connectTimeout(8)
                ->timeout(25)
                ->get(self::EVENT, ['eventId' => $eventId]);

            $payload = $response->json() ?? [];
            $event = $payload['data'] ?? null;

            if (! $response->successful() || ! is_array($event) || ! isset($event['markets'])) {
                return null;
            }

            Cache::put('sportybet:event:'.$eventId, $event, now()->addMinutes(30));

            return $event;
        } catch (Throwable) {
            return null;
        }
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

        $first = Http::withHeaders($this->headers())
            ->connectTimeout(8)
            ->timeout(30)
            ->get(self::FEED, $query + ['pageNum' => 1]);

        if (! $first->successful()) {
            return [];
        }

        $data = $first->json('data') ?? [];
        $events = $this->collectEvents($data);
        $total = (int) ($data['totalNum'] ?? 0);
        $pages = min(20, (int) ceil($total / 100));

        // Fetch the remaining pages in parallel; a full window can span
        // several hundred events.
        if ($pages > 1) {
            $responses = Http::pool(function ($pool) use ($query, $pages): array {
                $requests = [];

                for ($page = 2; $page <= $pages; $page++) {
                    $requests[] = $pool->as((string) $page)
                        ->withHeaders($this->headers())
                        ->connectTimeout(8)
                        ->timeout(30)
                        ->get(self::FEED, $query + ['pageNum' => $page]);
                }

                return $requests;
            });

            foreach ($responses as $response) {
                if (is_object($response) && method_exists($response, 'successful') && $response->successful()) {
                    $events = array_merge($events, $this->collectEvents($response->json('data') ?? []));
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
        $left = $this->normalise($sportyBet);
        $right = $this->normalise($ours);

        if ($left === '' || $right === '') {
            return false;
        }

        return $left === $right
            || str_contains($left, $right)
            || str_contains($right, $left)
            || TeamNameKey::matches($sportyBet, $ours);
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
     * @param  array<int, array<string, mixed>>  $legs
     * @return string|null The bracketed deadline when the code resolves, null when it does not.
     */
    private function verifies(string $code, array $legs): ?string
    {
        try {
            $response = Http::withHeaders($this->headers())
                ->connectTimeout(5)
                ->timeout(25)
                ->get(self::SHARE.'/'.rawurlencode($code));

            $body = $response->json() ?? [];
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
        } catch (Throwable) {
            return null;
        }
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
