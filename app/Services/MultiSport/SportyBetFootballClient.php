<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use App\Services\Football\TeamNameKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Upcoming football events from SportyBet used to fill competitions the
 * primary and API-Football feeds do not publish yet.
 */
class SportyBetFootballClient
{
    private const FEED = 'https://www.sportybet.com/api/ng/factsCenter/pcUpcomingEvents';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    public function __construct(private readonly int $timeout = 30) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingEvents(int $timelineHours = 24): array
    {
        $timeline = max(12, min(24 * 7, $timelineHours));
        $events = [];
        $totalExpected = null;
        $success = false;
        $error = null;
        $statusCode = null;
        $started = microtime(true);

        for ($page = 1; $page <= 5; $page++) {
            $pageSucceeded = false;

            for ($attempt = 1; $attempt <= 4; $attempt++) {
                try {
                    $response = Http::withHeaders([
                        'Accept' => 'application/json, text/plain, */*',
                        'Origin' => 'https://www.sportybet.com',
                        'Referer' => 'https://www.sportybet.com/ng/',
                        'Current-Country' => 'NG',
                        'User-Agent' => self::USER_AGENT,
                    ])
                        ->connectTimeout(8)
                        ->timeout($this->timeout)
                        ->get(self::FEED, [
                            'sportId' => 'sr:sport:1',
                            'marketId' => '1',
                            'pageSize' => 100,
                            'pageNum' => $page,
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
                    Log::warning('SportyBet football feed request failed', ['page' => $page, 'error' => $error]);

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
            'provider' => 'sportybet-football',
            'endpoint' => 'pcUpcomingEvents',
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => ['sportId' => 'sr:sport:1', 'timeline' => $timeline],
            'response_excerpt' => null,
            'error' => $error,
        ]);

        return $events;
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $tournament
     * @return array<string, mixed>|null
     */
    private function normalize(array $event, array $tournament = []): ?array
    {
        $rawId = (string) ($event['eventId'] ?? '');
        $eventId = preg_replace('/^sr:match:/', '', $rawId) ?? '';
        $homeName = trim(preg_replace('/\s+/', ' ', (string) ($event['homeTeamName'] ?? '')) ?? '');
        $awayName = trim(preg_replace('/\s+/', ' ', (string) ($event['awayTeamName'] ?? '')) ?? '');
        $startMs = (int) ($event['estimateStartTime'] ?? 0);

        if ($eventId === '' || $homeName === '' || $awayName === '' || $startMs <= 0) {
            return null;
        }

        $haystack = strtolower($homeName.' '.$awayName.' '.(string) ($tournament['name'] ?? ''));

        if (preg_match('/virtual|simulated|esport|cyber/i', $haystack) === 1) {
            return null;
        }

        $kickoff = Carbon::createFromTimestampMs($startMs)->utc();
        $topic = trim((string) ($tournament['name'] ?? data_get($event, 'sport.category.tournament.name', '')));
        $category = trim((string) ($tournament['categoryName'] ?? data_get($event, 'sport.category.name', '')));
        $tournamentIdRaw = (string) ($tournament['id'] ?? data_get($event, 'sport.category.tournament.id', ''));
        $tournamentId = preg_replace('/^sr:(?:simple_)?tournament:/', '', $tournamentIdRaw) ?? $tournamentIdRaw;

        return [
            'provider_id' => "sportybet:football:{$eventId}",
            'sport' => 'football',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => 'scheduled',
            'minute' => null,
            'venue' => null,
            'league' => [
                'provider_id' => 'sportybet:football:tournament:'.($tournamentId !== '' ? $tournamentId : md5($topic)),
                'name' => $topic !== '' ? $topic : ($category !== '' ? $category : 'Football'),
                'short_name' => $topic !== '' ? $topic : 'Football',
                'country' => $category !== '' && $category !== 'International' ? $category : null,
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => 8,
                'round' => null,
            ],
            'home' => [
                'provider_id' => 'sportybet:football:'.(implode('-', collect(TeamNameKey::tokens($homeName))->sort()->values()->all()) ?: md5($homeName)),
                'name' => $homeName,
                'short_name' => $homeName,
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'sportybet:football:'.(implode('-', collect(TeamNameKey::tokens($awayName))->sort()->values()->all()) ?: md5($awayName)),
                'name' => $awayName,
                'short_name' => $awayName,
                'logo' => null,
            ],
            'home_score' => null,
            'away_score' => null,
            'raw' => [
                'source' => 'sportybet',
                'sport' => 'football',
                'event_id' => $rawId,
            ],
        ];
    }
}
