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
 * Ice-hockey fixtures, results and market context from SportyBet's public
 * event feeds. It covers KHL, VHL, MHL, WHL and other leagues that ESPN does
 * not publish, and supplies finished results for the hockey model.
 */
class SportyBetIceHockeyClient
{
    private const FEED = 'https://www.sportybet.com/api/ng/factsCenter/pcUpcomingEvents';

    private const EVENT = 'https://www.sportybet.com/api/ng/factsCenter/event';

    private const RESULTS = 'https://www.sportybet.com/api/ng/factsCenter/eventResultList';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    private const SPORT_ID = 'sr:sport:4';

    public function __construct(private readonly int $timeout = 25) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingEvents(int $timelineHours = 168): array
    {
        $timeline = max(24, min(24 * 14, $timelineHours));
        $cacheKey = 'sportybet:ice_hockey:upcoming:'.$timeline;
        $cached = Cache::get($cacheKey);
        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $error = null;
        $events = [];

        try {
            $first = $this->request(self::FEED, [
                'sportId' => self::SPORT_ID,
                'marketId' => '1',
                'pageSize' => 100,
                'pageNum' => 1,
                'option' => 1,
                'timeline' => $timeline,
            ]);
            $statusCode = $first['status'];
            $error = $first['error'];

            if ($first['ok'] && (int) ($first['body']['bizCode'] ?? 0) === 10000) {
                $success = true;
                $data = $first['body']['data'] ?? [];
                $total = (int) ($data['totalNum'] ?? 0);
                $pages = min(5, max(1, (int) ceil($total / 100)));
                $this->collect($data, $events);

                for ($page = 2; $page <= $pages; $page++) {
                    usleep(450_000);
                    $next = $this->request(self::FEED, [
                        'sportId' => self::SPORT_ID,
                        'marketId' => '1',
                        'pageSize' => 100,
                        'pageNum' => $page,
                        'option' => 1,
                        'timeline' => $timeline,
                    ]);

                    if (! $next['ok'] || (int) ($next['body']['bizCode'] ?? 0) !== 10000) {
                        $error = $next['error'] ?? $error;

                        break;
                    }

                    $this->collect($next['body']['data'] ?? [], $events);
                }
            }
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            Log::warning('SportyBet ice-hockey feed request failed', ['error' => $error]);
        }

        SportsApiLog::create([
            'provider' => 'sportybet-ice-hockey',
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
     * Finished ice-hockey fixtures for one UTC day.
     *
     * @return array<int, array<string, mixed>>
     */
    public function resultsForDate(Carbon|string $date): array
    {
        $day = $date instanceof Carbon ? $date->copy()->utc() : Carbon::parse((string) $date, 'UTC');
        $start = $day->copy()->startOfDay()->getTimestampMs();
        $end = $day->copy()->endOfDay()->getTimestampMs();
        $rows = [];
        $seen = 0;
        $page = 1;

        do {
            $response = $this->request(self::RESULTS, [
                'sportId' => self::SPORT_ID,
                'pageNum' => $page,
                'pageSize' => 100,
                'startTime' => $start,
                'endTime' => $end,
            ]);

            if (! $response['ok'] || (int) ($response['body']['bizCode'] ?? 0) !== 10000) {
                Log::warning('SportyBet ice-hockey results request failed', [
                    'date' => $day->toDateString(),
                    'page' => $page,
                    'error' => $response['error'] ?? null,
                    'biz_code' => $response['body']['bizCode'] ?? null,
                ]);

                break;
            }

            $data = $response['body']['data'] ?? [];
            $total = (int) ($data['totalNum'] ?? 0);
            $pageEvents = 0;

            foreach ((array) ($data['tournaments'] ?? []) as $tournament) {
                foreach ((array) ($tournament['events'] ?? []) as $event) {
                    if (! is_array($event)) {
                        continue;
                    }

                    $pageEvents++;
                    $row = $this->normalize($event, $tournament);

                    if ($row !== null && $row['status'] === 'finished') {
                        $rows[] = $row;
                    }
                }
            }

            $seen += $pageEvents;
            $page++;
        } while ($pageEvents > 0 && $seen < $total && $page <= 6);

        return $rows;
    }

    /**
     * Normalize a single event-detail response (used for fixtures that started
     * between upcoming-feed refreshes).
     *
     * @return array<string, mixed>|null
     */
    public function eventRow(string $eventId): ?array
    {
        $eventId = trim($eventId);

        if ($eventId === '') {
            return null;
        }

        $response = $this->request(self::EVENT, [
            'eventId' => $eventId,
            'productId' => 3,
        ]);

        if (! $response['ok'] || (int) ($response['body']['bizCode'] ?? 0) !== 10000) {
            return null;
        }

        $event = $response['body']['data'] ?? null;

        return is_array($event) ? $this->normalize($event) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function collect(array $data, array &$rows): void
    {
        foreach ((array) ($data['tournaments'] ?? []) as $tournament) {
            foreach ((array) ($tournament['events'] ?? []) as $event) {
                if (! is_array($event)) {
                    continue;
                }

                $row = $this->normalize($event, is_array($tournament) ? $tournament : []);

                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }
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

        $topic = trim((string) (data_get($event, 'sport.category.tournament.name')
            ?? ($tournament['name'] ?? 'Ice Hockey')));
        $category = trim((string) (data_get($event, 'sport.category.name') ?? ''));
        $haystack = mb_strtolower($homeName.' '.$awayName.' '.$topic);

        if (preg_match('/simulated|esports|cyber|virtual/i', $haystack) === 1) {
            return null;
        }

        $kickoff = Carbon::createFromTimestampMs($startMs)->utc();
        $tournamentIdRaw = (string) (data_get($event, 'sport.category.tournament.id')
            ?? ($tournament['id'] ?? ''));
        $tournamentId = preg_replace('/^sr:(?:simple_)?tournament:/', '', $tournamentIdRaw) ?? $tournamentIdRaw;
        $leagueName = $topic !== '' ? $topic : ($category !== '' ? $category : 'Ice Hockey');
        $matchStatus = strtolower(trim((string) ($event['matchStatus'] ?? '')));
        $finished = in_array($matchStatus, ['ended', 'aet', 'ap', 'after extra time', 'after penalties', 'finished', 'ft'], true)
            || (int) ($event['status'] ?? 0) === 4;

        $periodScores = is_array($event['gameScore'] ?? null) ? $event['gameScore'] : [];
        $regularTimeScore = is_array($event['regularTimeScore'] ?? null) ? $event['regularTimeScore'] : [];
        $finalScore = $this->parseScore($event['setScore'] ?? null) ?? $this->sumPeriods($periodScores);
        $regulationScore = $this->regulationScore($periodScores, $regularTimeScore, $finalScore);

        return [
            'provider_id' => "sportybet:ice_hockey:{$eventId}",
            'sport' => 'ice_hockey',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => $finished ? 'finished' : 'scheduled',
            'minute' => null,
            'venue' => is_array($event['fixtureVenue'] ?? null) ? ($event['fixtureVenue']['name'] ?? null) : null,
            'league' => [
                'provider_id' => 'sportybet:ice_hockey:tournament:'.($tournamentId !== '' ? $tournamentId : md5($leagueName)),
                'name' => $leagueName,
                'short_name' => $leagueName,
                'country' => $category !== '' && $category !== 'International' ? $category : null,
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => $this->priority($haystack),
                'round' => null,
            ],
            'home' => [
                'provider_id' => 'sportybet:ice_hockey:team:'.Str::slug($homeName),
                'name' => $homeName,
                'short_name' => Str::limit($homeName, 30, ''),
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'sportybet:ice_hockey:team:'.Str::slug($awayName),
                'name' => $awayName,
                'short_name' => Str::limit($awayName, 30, ''),
                'logo' => null,
            ],
            'home_score' => $finished ? ($finalScore[0] ?? null) : null,
            'away_score' => $finished ? ($finalScore[1] ?? null) : null,
            'ht_home_score' => null,
            'ht_away_score' => null,
            'raw' => [
                'source' => 'sportybet',
                'sport' => 'ice_hockey',
                'event_id' => $eventIdRaw,
                'game_id' => $event['gameId'] ?? null,
                'category' => $category ?: null,
                'tournament_id' => $tournamentIdRaw ?: null,
                'match_status' => $matchStatus ?: null,
                'hockey_stats' => [
                    'period_scores' => $periodScores,
                    'regular_time_periods' => $regularTimeScore,
                    'regulation_home' => $regulationScore[0] ?? null,
                    'regulation_away' => $regulationScore[1] ?? null,
                    'final_home' => $finalScore[0] ?? null,
                    'final_away' => $finalScore[1] ?? null,
                ],
            ],
        ];
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function parseScore(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/^\s*(\d+)\s*:\s*(\d+)\s*$/', $value, $matches) !== 1) {
            return null;
        }

        return [(int) $matches[1], (int) $matches[2]];
    }

    /**
     * @param  array<int, mixed>  $periods
     * @return array{0: int, 1: int}|null
     */
    private function sumPeriods(array $periods): ?array
    {
        $home = 0;
        $away = 0;
        $found = false;

        foreach ($periods as $period) {
            $score = $this->parseScore($period);

            if ($score === null) {
                continue;
            }

            $found = true;
            $home += $score[0];
            $away += $score[1];
        }

        return $found ? [$home, $away] : null;
    }

    /**
     * @param  array<int, mixed>  $periodScores
     * @param  array<int, mixed>  $regularTimeScore
     * @param  array{0: int, 1: int}|null  $finalScore
     * @return array{0: int, 1: int}|null
     */
    private function regulationScore(array $periodScores, array $regularTimeScore, ?array $finalScore): ?array
    {
        if (count($periodScores) >= 3) {
            return $this->sumPeriods(array_slice($periodScores, 0, 3));
        }

        if (count($regularTimeScore) >= 2) {
            $sum = $this->sumPeriods($regularTimeScore);

            if ($sum !== null) {
                return $sum;
            }
        }

        return $finalScore;
    }

    private function priority(string $haystack): int
    {
        return match (true) {
            str_contains($haystack, 'nhl') => 1,
            str_contains($haystack, 'khl') => 2,
            str_contains($haystack, 'vhl') => 4,
            str_contains($haystack, 'mhl'),
            str_contains($haystack, 'whl') => 5,
            default => 6,
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{ok: bool, status: ?int, body: array<string, mixed>, error: ?string}
     */
    private function request(string $url, array $params): array
    {
        $error = null;

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/json, text/plain, */*',
                    'Origin' => 'https://www.sportybet.com',
                    'Referer' => 'https://www.sportybet.com/ng/',
                    'Current-Country' => 'NG',
                    'User-Agent' => self::USER_AGENT,
                ])
                    ->connectTimeout(10)
                    ->timeout($this->timeout)
                    ->get($url, $params + ['_t' => (int) (microtime(true) * 1000)]);

                $body = $response->json() ?? [];
                $bizCode = (int) ($body['bizCode'] ?? 0);

                if ($response->successful() && $bizCode === 10000) {
                    return ['ok' => true, 'status' => $response->status(), 'body' => $body, 'error' => null];
                }

                $error = mb_substr($response->body(), 0, 1000);

                if ($bizCode === 19411 || str_contains(strtolower((string) ($body['message'] ?? '')), 'rate limit')) {
                    if ($attempt < 4) {
                        usleep(2_500_000 * $attempt);

                        continue;
                    }
                }

                if ($attempt < 4) {
                    usleep(900_000 * $attempt);

                    continue;
                }

                return ['ok' => false, 'status' => $response->status(), 'body' => $body, 'error' => $error];
            } catch (Throwable $exception) {
                $error = $exception->getMessage();

                if ($attempt < 4) {
                    usleep(1_200_000 * $attempt);
                }
            }
        }

        return ['ok' => false, 'status' => null, 'body' => [], 'error' => $error];
    }
}
