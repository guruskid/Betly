<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use App\Services\Football\TeamNameKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Upcoming darts fixtures from SportyBet's public event feed, including the
 * first-leg checkout total market used to anchor the darts prior model.
 */
class SportyBetDartsClient
{
    private const FEED = 'https://www.sportybet.com/api/gh/factsCenter/pcUpcomingEvents';

    private const EVENT = 'https://www.sportybet.com/api/gh/factsCenter/event';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    private const SPORT_ID = 'sr:sport:22';

    public function __construct(private readonly int $timeout = 25) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingEvents(int $timelineHours = 720): array
    {
        $timeline = max(24, min(24 * 30, $timelineHours));
        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $error = null;
        $events = [];
        $totalExpected = null;
        $pageNum = 1;

        for ($pageNum = 1; $pageNum <= 6; $pageNum++) {
            $pageSucceeded = false;

            for ($attempt = 1; $attempt <= 5; $attempt++) {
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

                    if ($attempt < 5) {
                        usleep(4_000_000 * $attempt);

                        continue;
                    }
                } catch (Throwable $exception) {
                    $error = $exception->getMessage();
                    Log::warning('SportyBet darts feed request failed', ['error' => $error, 'page' => $pageNum]);

                    if ($attempt < 5) {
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

            usleep(800_000);
        }

        SportsApiLog::create([
            'provider' => 'sportybet-darts',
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
     * De-vigged 1st leg checkout total prices for a darts event.
     *
     * @return array{source: string, line: float, under: float, over: float}|null
     */
    public function checkoutTotalOdds(string $eventId): ?array
    {
        $odds = $this->eventOdds($eventId);

        return $odds['checkout_total'] ?? null;
    }

    /**
     * Winner and 1st-leg checkout total odds for a darts event.
     *
     * @return array{source: string, home?: float, away?: float, checkout_total?: array{source: string, line: float, under: float, over: float}}|null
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
                        $prices = [];

                        foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                            if (! is_array($outcome) || ! is_numeric($outcome['odds'] ?? null) || (float) $outcome['odds'] <= 1.0) {
                                continue;
                            }

                            $outcomeId = (string) ($outcome['id'] ?? '');
                            $label = strtolower((string) ($outcome['desc'] ?? ''));

                            if ($outcomeId === '4' || str_contains($label, 'home')) {
                                $prices['home'] = (float) $outcome['odds'];
                            } elseif ($outcomeId === '5' || str_contains($label, 'away')) {
                                $prices['away'] = (float) $outcome['odds'];
                            }
                        }

                        if (isset($prices['home'], $prices['away'])) {
                            $result['home'] = $prices['home'];
                            $result['away'] = $prices['away'];
                        }

                        continue;
                    }

                    if ($marketId !== '1260' && ! str_contains($description, 'checkout total')) {
                        continue;
                    }

                    $line = 40.5;
                    if (preg_match('/total=([0-9.]+)/', (string) ($market['specifier'] ?? ''), $matches) === 1) {
                        $line = (float) $matches[1];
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

                    if (isset($prices['under'], $prices['over'])) {
                        $result['checkout_total'] = ['source' => 'sportybet', 'line' => $line] + $prices;
                    }
                }

                return count($result) > 1 ? $result : null;
            } catch (Throwable $exception) {
                Log::warning('SportyBet darts event request failed', [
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
        $topic = (string) ($event['sport']['category']['tournament']['name'] ?? $tournament['name'] ?? 'Darts');
        $category = (string) ($event['sport']['category']['name'] ?? $tournament['categoryName'] ?? 'International');
        $tournamentIdRaw = (string) ($tournament['id'] ?? $event['sport']['category']['tournament']['id'] ?? '');
        $tournamentId = preg_replace('/^sr:(?:simple_)?tournament:/', '', $tournamentIdRaw) ?? $tournamentIdRaw;

        return [
            'provider_id' => "sportybet:darts:{$eventId}",
            'sport' => 'darts',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => 'scheduled',
            'minute' => null,
            'venue' => null,
            'league' => [
                'provider_id' => 'sportybet:darts:tournament:'.($tournamentId !== '' ? $tournamentId : md5($topic)),
                'name' => $topic !== '' ? $topic : 'Darts',
                'short_name' => $topic !== '' ? $topic : 'Darts',
                'country' => $category !== '' ? $category : 'International',
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => 4,
                'round' => null,
            ],
            'home' => [
                'provider_id' => 'sportybet:darts:'.$this->playerKey($homeName),
                'name' => $homeName,
                'short_name' => $homeName,
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'sportybet:darts:'.$this->playerKey($awayName),
                'name' => $awayName,
                'short_name' => $awayName,
                'logo' => null,
            ],
            'home_score' => null,
            'away_score' => null,
            'raw' => [
                'source' => 'sportybet',
                'sport' => 'darts',
                'event_id' => $eventIdRaw,
            ],
        ];
    }

    private function playerKey(string $name): string
    {
        $tokens = TeamNameKey::tokens($name);
        sort($tokens);

        return implode('-', $tokens) ?: strtolower(preg_replace('/[^a-z0-9]+/', '-', $name) ?? 'player');
    }
}
