<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use App\Services\Football\TeamNameKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Upcoming table-tennis fixtures from SportyBet's public event feed.
 *
 * The feed is the same catalogue the booking-code resolver uses, so imported
 * matches keep the bookmaker's event ids, tournament names and player names.
 */
class SportyBetTableTennisClient
{
    private const FEED = 'https://www.sportybet.com/api/ng/factsCenter/pcUpcomingEvents';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    private const SPORT_ID = 'sr:sport:20';

    public function __construct(private readonly int $timeout = 25) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingEvents(int $timelineHours = 72): array
    {
        $timeline = max(24, min(24 * 14, $timelineHours));
        $cacheKey = 'sportybet:table_tennis:upcoming:'.$timeline;
        $cached = Cache::get($cacheKey);

        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $error = null;
        $events = [];
        $pageNum = 1;
        $totalPages = null;

        do {
            $attempted = false;

            for ($attempt = 1; $attempt <= 3; $attempt++) {
                try {
                    $response = Http::withHeaders([
                        'Accept' => 'application/json, text/plain, */*',
                        'Content-Type' => 'application/json',
                        'Origin' => 'https://www.sportybet.com',
                        'Referer' => 'https://www.sportybet.com/ng/',
                        'Current-Country' => 'NG',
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
                            'productId' => 3,
                            '_t' => (int) (microtime(true) * 1000),
                        ]);

                    $statusCode = $response->status();
                    $body = $response->json() ?? [];
                    $bizCode = (int) ($body['bizCode'] ?? 0);

                    if ($response->successful() && $bizCode === 10000) {
                        $success = true;
                        $attempted = true;
                        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
                        $pageSize = max(1, (int) ($data['pageSize'] ?? 0));
                        $total = (int) ($data['totalNum'] ?? 0);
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

                        // SportyBet caps this feed at ten rows per page even
                        // when a larger pageSize is requested, and omits
                        // pageSize from the response. Derive the effective page
                        // size from the rows returned so pages 2+ are fetched.
                        if ($pageSize <= 1 || $pageSize > 10) {
                            $pageSize = max(1, $pageEvents);
                        }

                        $totalPages = $total > 0 ? min(40, (int) ceil($total / $pageSize)) : 1;

                        break;
                    }

                    $error = mb_substr($response->body(), 0, 1000);

                    if (($bizCode === 19411 || str_contains(strtolower((string) ($body['message'] ?? '')), 'rate limit'))
                        && $attempt < 3) {
                        usleep(4_000_000 * $attempt);

                        continue;
                    }

                    break;
                } catch (Throwable $exception) {
                    $error = $exception->getMessage();
                    Log::warning('SportyBet table tennis feed request failed', ['error' => $error, 'page' => $pageNum]);

                    if ($attempt < 3) {
                        usleep(1_500_000 * $attempt);
                    }
                }
            }

            if (! $attempted) {
                break;
            }

            $pageNum++;

            if ($totalPages !== null && $pageNum <= $totalPages) {
                usleep(500_000);
            }
        } while ($totalPages !== null && $pageNum <= $totalPages && count($events) < $total);

        SportsApiLog::create([
            'provider' => 'sportybet-table-tennis',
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
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $tournament
     * @return array<string, mixed>|null
     */
    private function normalize(array $event, array $tournament = []): ?array
    {
        $eventIdRaw = (string) ($event['eventId'] ?? '');
        $eventId = preg_replace('/^sr:match:/', '', $eventIdRaw) ?? '';
        $homeName = $this->playerName((string) ($event['homeTeamName'] ?? ''));
        $awayName = $this->playerName((string) ($event['awayTeamName'] ?? ''));
        $topic = (string) ($event['sport']['category']['tournament']['name']
            ?? $event['tournamentName']
            ?? $tournament['name']
            ?? '');
        $category = (string) ($event['sport']['category']['name'] ?? $tournament['categoryName'] ?? '');
        $haystack = mb_strtolower($topic.' '.$category);

        if ($eventId === '' || $homeName === '' || $awayName === '') {
            return null;
        }

        if (preg_match('/virtual|simulated|\bsrl\b|esport/i', $haystack) === 1) {
            return null;
        }

        $startMs = (int) ($event['estimateStartTime'] ?? 0);

        if ($startMs <= 0) {
            return null;
        }

        $kickoff = Carbon::createFromTimestampMs($startMs)->utc();
        $tournamentIdRaw = (string) ($event['sport']['category']['tournament']['id']
            ?? $event['tournamentId']
            ?? $tournament['id']
            ?? '');
        $tournamentId = preg_replace('/^sr:tournament:/', '', $tournamentIdRaw) ?? $tournamentIdRaw;
        $homeId = $this->playerKey($homeName);
        $awayId = $this->playerKey($awayName);

        return [
            'provider_id' => "sportybet:table_tennis:{$eventId}",
            'sport' => 'table_tennis',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => 'scheduled',
            'minute' => null,
            'venue' => is_array($event['fixtureVenue'] ?? null)
                ? ($event['fixtureVenue']['name'] ?? null)
                : null,
            'league' => [
                'provider_id' => 'sportybet:table_tennis:tournament:'.$tournamentId,
                'name' => $topic !== '' ? $topic : ($category !== '' ? $category : 'Table Tennis'),
                'short_name' => $topic !== '' ? Str::limit($topic, 30, '') : 'Table Tennis',
                'country' => null,
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => $this->priority($haystack),
                'round' => $category !== '' ? $category : null,
            ],
            'home' => [
                'provider_id' => 'tttotals:player:'.$homeId,
                'name' => $homeName,
                'short_name' => Str::limit($homeName, 30, ''),
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'tttotals:player:'.$awayId,
                'name' => $awayName,
                'short_name' => Str::limit($awayName, 30, ''),
                'logo' => null,
            ],
            'home_score' => null,
            'away_score' => null,
            'raw' => [
                'source' => 'sportybet',
                'sport' => 'table_tennis',
                'event_id' => $eventIdRaw,
                'game_id' => $event['gameId'] ?? null,
                'category' => $category !== '' ? $category : null,
                'tournament_id' => $tournamentIdRaw !== '' ? $tournamentIdRaw : null,
            ],
        ];
    }

    private function playerName(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', $name) ?? $name);
    }

    private function playerKey(string $name): string
    {
        $tokens = array_values(array_filter(
            TeamNameKey::tokens($name),
            fn (string $token): bool => ! in_array($token, ['sr', 'snr', 'jr', 'jnr'], true),
        ));
        sort($tokens);

        return implode('-', $tokens) ?: Str::slug($name);
    }

    private function priority(string $haystack): int
    {
        if (str_contains($haystack, 'setka')) {
            return 2;
        }

        if (str_contains($haystack, 'tt elite') || str_contains($haystack, 'tt cup') || str_contains($haystack, 'czech')) {
            return 4;
        }

        return 6;
    }
}
