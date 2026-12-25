<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Real upcoming tennis fixtures from SportyBet's public event feed.
 *
 * This is the same feed the builder uses to book a slip, so imported matches
 * match the bookmaker's own event ids and player names. Simulated-reality and
 * doubles events are excluded because they are not singles match-winner
 * markets the model models.
 */
class SportyBetTennisClient
{
    private const FEED = 'https://www.sportybet.com/api/ng/factsCenter/pcUpcomingEvents';

    private const EVENT = 'https://www.sportybet.com/api/ng/factsCenter/event';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    private const SPORT_ID = 'sr:sport:5';

    public function __construct(private readonly int $timeout = 25) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingEvents(int $timelineHours = 168): array
    {
        $timeline = max(24, min(24 * 21, $timelineHours));
        $cacheKey = 'sportybet:tennis:upcoming:'.$timeline;
        $cached = Cache::get($cacheKey);

        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $error = null;
        $events = [];

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/json, text/plain, */*',
                    'Content-Type' => 'application/json',
                    'Origin' => 'https://www.sportybet.com',
                    'Referer' => 'https://www.sportybet.com/ng/',
                    'User-Agent' => self::USER_AGENT,
                ])
                    ->connectTimeout(8)
                    ->timeout($this->timeout)
                    ->get(self::FEED, [
                        'sportId' => self::SPORT_ID,
                        'marketId' => '1',
                        'pageSize' => 100,
                        'pageNum' => 1,
                        'option' => 1,
                        'timeline' => $timeline,
                    ]);

                $statusCode = $response->status();
                $body = $response->json() ?? [];
                $bizCode = (int) ($body['bizCode'] ?? 0);

                if ($response->successful() && $bizCode === 10000) {
                    $success = true;

                    foreach ((array) ($body['data']['tournaments'] ?? []) as $tournament) {
                        foreach ((array) ($tournament['events'] ?? []) as $event) {
                            if (! is_array($event)) {
                                continue;
                            }

                            $row = $this->normalize($event);

                            if ($row !== null) {
                                $events[] = $row;
                            }
                        }
                    }

                    break;
                }

                $error = mb_substr($response->body(), 0, 1000);

                if ($bizCode === 19411 || str_contains(strtolower((string) ($body['message'] ?? '')), 'rate limit')) {
                    if ($attempt < 3) {
                        usleep(1_200_000 * $attempt);

                        continue;
                    }
                }

                break;
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
                Log::warning('SportyBet tennis feed request failed', ['error' => $error]);

                if ($attempt < 3) {
                    usleep(500_000 * $attempt);
                }
            }
        }

        SportsApiLog::create([
            'provider' => 'sportybet-tennis',
            'endpoint' => 'pcUpcomingEvents',
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => ['sportId' => self::SPORT_ID, 'timeline' => $timeline],
            'response_excerpt' => null,
            'error' => $error,
        ]);

        if ($success && $events !== []) {
            Cache::put($cacheKey, $events, now()->addMinutes(5));

            return $events;
        }

        return is_array($cached) ? $cached : [];
    }

    /**
     * Pre-match match-winner odds for a tennis event.
     *
     * SportyBet can return several "Winner" markets for the same event
     * (pre-match and live products); the pre-match product is selected so the
     * model uses the real bookmaker line rather than an in-play 50/50 book.
     *
     * @return array{source: string, home: float, away: float}|null
     */
    public function eventOdds(string $eventId): ?array
    {
        if (trim($eventId) === '') {
            return null;
        }

        $headers = [
            'Accept' => 'application/json, text/plain, */*',
            'Origin' => 'https://www.sportybet.com',
            'Referer' => 'https://www.sportybet.com/ng/',
            'Current-Country' => 'NG',
            'User-Agent' => self::USER_AGENT,
        ];

        for ($attempt = 1; $attempt <= 3; $attempt++) {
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
                    if ($attempt < 3) {
                        usleep(2_000_000 * $attempt);

                        continue;
                    }

                    return null;
                }

                $candidates = [];

                foreach ((array) data_get($body, 'data.markets', []) as $market) {
                    if (! is_array($market)) {
                        continue;
                    }

                    $marketId = (string) ($market['id'] ?? '');
                    $description = strtolower((string) ($market['desc'] ?? $market['name'] ?? ''));

                    if ($marketId !== '186' && $description !== 'winner' && ! str_contains($description, 'match winner')) {
                        continue;
                    }

                    $prices = [];

                    foreach ((array) ($market['outcomes'] ?? []) as $outcome) {
                        if (! is_array($outcome)) {
                            continue;
                        }

                        if (isset($outcome['isActive']) && (int) $outcome['isActive'] === 0) {
                            continue;
                        }

                        if (! is_numeric($outcome['odds'] ?? null) || (float) $outcome['odds'] <= 1.0) {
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

                    if (! isset($prices['home'], $prices['away'])) {
                        continue;
                    }

                    $priority = (int) ($market['product'] ?? 0) === 3
                        ? 2
                        : ((int) ($market['status'] ?? 0) === 0 ? 1 : 0);

                    $candidates[] = [
                        'priority' => $priority,
                        'home' => $prices['home'],
                        'away' => $prices['away'],
                    ];
                }

                if ($candidates === []) {
                    return null;
                }

                usort($candidates, fn (array $left, array $right): int => $right['priority'] <=> $left['priority']);
                $chosen = $candidates[0];

                return [
                    'source' => 'sportybet',
                    'home' => $chosen['home'],
                    'away' => $chosen['away'],
                ];
            } catch (Throwable $exception) {
                Log::warning('SportyBet tennis event odds request failed', [
                    'event_id' => $eventId,
                    'error' => $exception->getMessage(),
                ]);

                if ($attempt < 3) {
                    usleep(1_000_000 * $attempt);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null
     */
    private function normalize(array $event): ?array
    {
        $eventIdRaw = (string) ($event['eventId'] ?? '');
        $eventId = preg_replace('/^sr:match:/', '', $eventIdRaw) ?? '';
        $homeName = $this->playerName((string) ($event['homeTeamName'] ?? ''));
        $awayName = $this->playerName((string) ($event['awayTeamName'] ?? ''));
        $topic = (string) ($event['sport']['category']['tournament']['name'] ?? '');
        $category = (string) ($event['sport']['category']['name'] ?? '');
        $haystack = mb_strtolower($topic.' '.$category);

        if ($eventId === '' || $homeName === '' || $awayName === '') {
            return null;
        }

        // Simulated-reality virtual matches and doubles are not readable
        // singles match-winner markets.
        if (preg_match('/simulated|\bsrl\b/i', $haystack) === 1
            || str_contains(strtolower($topic), 'doubles')
            || str_contains($homeName, '/')
            || str_contains($awayName, '/')) {
            return null;
        }

        $startMs = (int) ($event['estimateStartTime'] ?? 0);

        if ($startMs <= 0) {
            return null;
        }

        $kickoff = Carbon::createFromTimestampMs($startMs)->utc();
        $tournamentIdRaw = (string) ($event['sport']['category']['tournament']['id'] ?? '');
        $tournamentId = preg_replace('/^sr:tournament:/', '', $tournamentIdRaw) ?? $tournamentIdRaw;
        $homeId = preg_replace('/^sr:competitor:/', '', (string) ($event['homeTeamId'] ?? $homeName)) ?? $homeName;
        $awayId = preg_replace('/^sr:competitor:/', '', (string) ($event['awayTeamId'] ?? $awayName)) ?? $awayName;

        return [
            'provider_id' => "sportybet:tennis:{$eventId}",
            'sport' => 'tennis',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => $this->status($event),
            'minute' => null,
            'venue' => is_array($event['fixtureVenue'] ?? null)
                ? ($event['fixtureVenue']['name'] ?? null)
                : null,
            'league' => [
                'provider_id' => 'sportybet:tennis:tournament:'.$tournamentId,
                'name' => $topic !== '' ? $topic : ($category !== '' ? $category : 'Tennis'),
                'short_name' => $topic !== '' ? $topic : 'Tennis',
                'country' => null,
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => $this->priority($haystack),
                'round' => $category !== '' ? $category : null,
            ],
            'home' => [
                'provider_id' => 'sportybet:tennis:'.$homeId,
                'name' => $homeName,
                'short_name' => Str::limit($homeName, 30, ''),
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'sportybet:tennis:'.$awayId,
                'name' => $awayName,
                'short_name' => Str::limit($awayName, 30, ''),
                'logo' => null,
            ],
            'home_score' => null,
            'away_score' => null,
            'raw' => [
                'source' => 'sportybet',
                'sport' => 'tennis',
                'event_id' => $eventIdRaw,
                'game_id' => $event['gameId'] ?? null,
                'category' => $category ?: null,
                'tournament_id' => $tournamentIdRaw ?: null,
            ],
        ];
    }

    private function playerName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);

        if (str_contains($name, ',')) {
            $parts = array_map('trim', explode(',', $name, 2));

            if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                $name = $parts[1].' '.$parts[0];
            }
        }

        return trim($name);
    }

    private function priority(string $haystack): int
    {
        return match (true) {
            str_contains($haystack, 'exhibition'),
            str_contains($haystack, 'the six'),
            str_contains($haystack, 'united cup') => 2,
            str_contains($haystack, 'atp'),
            str_contains($haystack, 'wta'),
            str_contains($haystack, 'grand slam') => 3,
            str_contains($haystack, 'challenger') => 4,
            str_contains($haystack, 'itf') => 8,
            default => 6,
        };
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function status(array $event): string
    {
        $status = mb_strtolower(trim((string) ($event['matchStatus'] ?? '')));

        return match (true) {
            str_contains($status, 'not start'), $status === '' => 'scheduled',
            str_contains($status, 'live'), str_contains($status, 'in play') => 'live',
            str_contains($status, 'finish'), str_contains($status, 'ended') => 'finished',
            str_contains($status, 'postpon') => 'postponed',
            str_contains($status, 'cancel') => 'cancelled',
            default => 'scheduled',
        };
    }
}
