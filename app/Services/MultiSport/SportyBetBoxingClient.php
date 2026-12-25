<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use App\Services\Football\TeamNameKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Upcoming boxing fixtures from SportyBet's public event feed so the Analyzer
 * can resolve boxing events even while a trained boxing model is unavailable.
 */
class SportyBetBoxingClient
{
    private const FEED = 'https://www.sportybet.com/api/gh/factsCenter/pcUpcomingEvents';

    private const EVENT = 'https://www.sportybet.com/api/gh/factsCenter/event';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    private const SPORT_ID = 'sr:sport:10';

    public function __construct(private readonly int $timeout = 25) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingEvents(int $timelineHours = 168): array
    {
        $timeline = max(24, min(24 * 30, $timelineHours));
        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $error = null;
        $events = [];
        $totalExpected = null;
        $pageNum = 1;

        for ($pageNum = 1; $pageNum <= 4; $pageNum++) {
            $pageSucceeded = false;

            for ($attempt = 1; $attempt <= 4; $attempt++) {
                try {
                    $response = Http::withHeaders([
                        'Accept' => 'application/json, text/plain, */*',
                        'Content-Type' => 'application/json',
                        'Origin' => 'https://www.sportybet.com',
                        'Referer' => 'https://www.sportybet.com/gh/',
                        'Current-Country' => 'GH',
                        'User-Agent' => self::USER_AGENT,
                    ])
                        ->connectTimeout(8)
                        ->timeout($this->timeout)
                        ->get(self::FEED, [
                            'sportId' => self::SPORT_ID,
                            'marketId' => '1',
                            'pageSize' => 10,
                            'pageNum' => $pageNum,
                            'option' => 1,
                            'timeline' => $timeline,
                            '_t' => (int) (microtime(true) * 1000),
                        ]);

                    $statusCode = $response->status();
                    $body = $response->json() ?? [];
                    $bizCode = (int) ($body['bizCode'] ?? 0);

                    if ($response->successful() && $bizCode === 10000) {
                        $success = true;
                        $pageSucceeded = true;
                        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
                        $totalExpected ??= (int) ($data['totalNum'] ?? 0);
                        $pageEvents = 0;

                        foreach ((array) ($data['tournaments'] ?? []) as $tournament) {
                            foreach ((array) ($tournament['events'] ?? []) as $event) {
                                if (! is_array($event)) {
                                    continue;
                                }

                                $row = $this->normalize($event, is_array($tournament) ? $tournament : []);

                                if ($row !== null) {
                                    $events[] = $row;
                                    $pageEvents++;
                                }
                            }
                        }

                        if ($pageEvents === 0) {
                            break 2;
                        }

                        break;
                    }

                    $error = mb_substr($response->body(), 0, 1000);

                    if ($attempt < 4) {
                        usleep(4_000_000 * $attempt);

                        continue;
                    }
                } catch (Throwable $exception) {
                    $error = $exception->getMessage();
                    Log::warning('SportyBet boxing feed request failed', ['error' => $error, 'page' => $pageNum]);

                    if ($attempt < 4) {
                        usleep(1_500_000 * $attempt);
                    }
                }
            }

            if (! $pageSucceeded) {
                break;
            }

            if ($totalExpected !== null && count($events) >= $totalExpected) {
                break;
            }

            usleep(500_000);
        }

        SportsApiLog::create([
            'provider' => 'sportybet-boxing',
            'endpoint' => 'pcUpcomingEvents',
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => ['sportId' => self::SPORT_ID, 'timeline' => $timeline],
            'response_excerpt' => null,
            'error' => $error,
        ]);

        return $success ? $events : [];
    }

    /**
     * Current two-way winner odds for a boxing event.
     *
     * @return array{source: string, home: float, away: float}|null
     */
    public function winnerOdds(string $eventId): ?array
    {
        $odds = $this->eventOdds($eventId);

        if ($odds === null || ! isset($odds['home'], $odds['away'])) {
            return null;
        }

        return ['source' => 'sportybet', 'home' => $odds['home'], 'away' => $odds['away']];
    }

    /**
     * All currently offered pre-match boxing odds: winner, round total and
     * whether the fight goes the distance.
     *
     * @return array<string, mixed>|null
     */
    public function eventOdds(string $eventId): ?array
    {
        if (trim($eventId) === '') {
            return null;
        }

        $headers = [
            'Accept' => 'application/json, text/plain, */*',
            'Origin' => 'https://www.sportybet.com',
            'Referer' => 'https://www.sportybet.com/gh/',
            'Current-Country' => 'GH',
            'User-Agent' => self::USER_AGENT,
        ];

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            try {
                $response = Http::withHeaders($headers)
                    ->connectTimeout(8)
                    ->timeout($this->timeout)
                    ->get(self::EVENT, [
                        'eventId' => $eventId,
                        '_t' => (int) (microtime(true) * 1000),
                    ]);

                $body = $response->json() ?? [];

                if ((int) ($body['bizCode'] ?? 0) !== 10000) {
                    if ($attempt < 4) {
                        usleep(3_000_000 * $attempt);

                        continue;
                    }

                    return null;
                }

                $result = ['source' => 'sportybet'];

                foreach ((array) data_get($body, 'data.markets', []) as $market) {
                    if (! is_array($market)) {
                        continue;
                    }

                    $marketId = (string) ($market['id'] ?? '');
                    $description = strtolower((string) ($market['desc'] ?? ''));

                    if ($marketId === '186' || $description === 'winner') {
                        $odds = [];

                        foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                            if (! is_array($outcome) || ! is_numeric($outcome['odds'] ?? null) || (float) $outcome['odds'] <= 1.0) {
                                continue;
                            }

                            $outcomeId = (string) ($outcome['id'] ?? '');
                            $label = strtolower((string) ($outcome['desc'] ?? ''));

                            if ($outcomeId === '4' || str_contains($label, 'home')) {
                                $odds['home'] = (float) $outcome['odds'];
                            } elseif ($outcomeId === '5' || str_contains($label, 'away')) {
                                $odds['away'] = (float) $outcome['odds'];
                            }
                        }

                        if (isset($odds['home'], $odds['away'])) {
                            $result['home'] = $odds['home'];
                            $result['away'] = $odds['away'];
                        }

                        continue;
                    }

                    if ($marketId === '18' || $description === 'over/under') {
                        $line = null;

                        if (preg_match('/total=([0-9]+(?:\.[0-9]+)?)/', (string) ($market['specifier'] ?? ''), $matches) === 1) {
                            $line = (float) $matches[1];
                        }

                        if ($line === null) {
                            continue;
                        }

                        $prices = [];

                        foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                            if (! is_array($outcome) || ! is_numeric($outcome['odds'] ?? null) || (float) $outcome['odds'] <= 1.0) {
                                continue;
                            }

                            $outcomeId = (string) ($outcome['id'] ?? '');
                            $label = strtolower((string) ($outcome['desc'] ?? ''));

                            if ($outcomeId === '12' || str_contains($label, 'over')) {
                                $prices['over'] = (float) $outcome['odds'];
                            } elseif ($outcomeId === '13' || str_contains($label, 'under')) {
                                $prices['under'] = (float) $outcome['odds'];
                            }
                        }

                        if (isset($prices['over'], $prices['under'])) {
                            $result['total_rounds'] = ['line' => $line] + $prices;
                        }

                        continue;
                    }

                    if ($marketId === '911'
                        || str_contains($description, 'go the distance')
                        || str_contains($description, 'goes the distance')) {
                        $prices = [];

                        foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                            if (! is_array($outcome) || ! is_numeric($outcome['odds'] ?? null) || (float) $outcome['odds'] <= 1.0) {
                                continue;
                            }

                            $outcomeId = (string) ($outcome['id'] ?? '');
                            $label = strtolower((string) ($outcome['desc'] ?? ''));

                            if ($outcomeId === '74' || $label === 'yes' || str_contains($label, 'yes')) {
                                $prices['yes'] = (float) $outcome['odds'];
                            } elseif ($outcomeId === '76' || $label === 'no' || str_contains($label, 'no')) {
                                $prices['no'] = (float) $outcome['odds'];
                            }
                        }

                        if (isset($prices['yes'], $prices['no'])) {
                            $result['fight_goes_distance'] = $prices;
                        }
                    }
                }

                return count($result) > 1 ? $result : null;
            } catch (Throwable $exception) {
                Log::warning('SportyBet boxing event request failed', [
                    'event_id' => $eventId,
                    'error' => $exception->getMessage(),
                ]);

                if ($attempt < 4) {
                    usleep(1_500_000 * $attempt);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $tournament
     * @return array<string, mixed>|null
     */
    private function normalize(array $event, array $tournament = []): ?array
    {
        $eventIdRaw = (string) ($event['eventId'] ?? '');
        $eventId = preg_replace('/^sr:match:/', '', $eventIdRaw) ?? '';
        $homeName = trim(preg_replace('/\s+/', ' ', (string) ($event['homeTeamName'] ?? '')) ?? '');
        $awayName = trim(preg_replace('/\s+/', ' ', (string) ($event['awayTeamName'] ?? '')) ?? '');
        $startMs = (int) ($event['estimateStartTime'] ?? 0);

        if ($eventId === '' || $homeName === '' || $awayName === '' || $startMs <= 0) {
            return null;
        }

        $kickoff = Carbon::createFromTimestampMs($startMs)->utc();
        $topic = (string) ($event['sport']['category']['tournament']['name'] ?? $tournament['name'] ?? 'Boxing');

        return [
            'provider_id' => "sportybet:boxing:{$eventId}",
            'sport' => 'boxing',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => 'scheduled',
            'minute' => null,
            'venue' => null,
            'league' => [
                'provider_id' => 'sportybet:boxing:international-matchups',
                'name' => $topic !== '' ? $topic : 'International Matchups',
                'short_name' => $topic !== '' ? $topic : 'Boxing',
                'country' => 'International',
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => 4,
                'round' => null,
            ],
            'home' => [
                'provider_id' => 'sportybet:boxing:'.$this->fighterKey($homeName),
                'name' => $homeName,
                'short_name' => $homeName,
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'sportybet:boxing:'.$this->fighterKey($awayName),
                'name' => $awayName,
                'short_name' => $awayName,
                'logo' => null,
            ],
            'home_score' => null,
            'away_score' => null,
            'raw' => [
                'source' => 'sportybet',
                'sport' => 'boxing',
                'event_id' => $eventIdRaw,
            ],
        ];
    }

    private function fighterKey(string $name): string
    {
        $tokens = TeamNameKey::tokens($name);
        sort($tokens);

        return implode('-', $tokens) ?: strtolower(preg_replace('/[^a-z0-9]+/', '-', $name) ?? 'fighter');
    }
}
