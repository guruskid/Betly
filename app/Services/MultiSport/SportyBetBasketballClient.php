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
 * Upcoming basketball fixtures from SportyBet's public event feed.
 *
 * SportyBet lists competitions beyond the API-Basketball free rolling window
 * (German BBL, French LNB, future cup rounds), so this fills the schedule while
 * API-Basketball supplies historical results for training.
 */
class SportyBetBasketballClient
{
    private const FEED = 'https://www.sportybet.com/api/ng/factsCenter/pcUpcomingEvents';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    private const SPORT_ID = 'sr:sport:2';

    public function __construct(private readonly int $timeout = 25) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingEvents(int $timelineHours = 168): array
    {
        $timeline = max(24, min(24 * 21, $timelineHours));
        $cacheKey = 'sportybet:basketball:upcoming:'.$timeline;
        $cached = Cache::get($cacheKey);

        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $error = null;
        $events = [];

        try {
            $first = $this->fetchPage(1, $timeline);
            $statusCode = $first['status'];
            $body = $first['body'];

            if (($first['ok'] ?? false) && (int) ($body['bizCode'] ?? 0) === 10000) {
                $success = true;
                $data = $body['data'] ?? [];
                $total = (int) ($data['totalNum'] ?? 0);
                $pages = min(6, max(1, (int) ceil($total / 100)));

                $this->collect($data, $events);

                for ($page = 2; $page <= $pages; $page++) {
                    usleep(350_000);
                    $next = $this->fetchPage($page, $timeline);

                    if (! ($next['ok'] ?? false) || (int) ($next['body']['bizCode'] ?? 0) !== 10000) {
                        $error = $next['error'] ?? $error;

                        break;
                    }

                    $this->collect($next['body']['data'] ?? [], $events);
                }
            } else {
                $error = $first['error'] ?? null;
            }
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            Log::warning('SportyBet basketball feed request failed', ['error' => $error]);
        }

        SportsApiLog::create([
            'provider' => 'sportybet-basketball',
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
     * @return array{ok: bool, status: ?int, body: array<string, mixed>, error: ?string}
     */
    private function fetchPage(int $page, int $timeline): array
    {
        $error = null;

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
                        'pageNum' => $page,
                        'option' => 1,
                        'timeline' => $timeline,
                    ]);

                $body = $response->json() ?? [];
                $bizCode = (int) ($body['bizCode'] ?? 0);

                if ($response->successful() && $bizCode === 10000) {
                    return ['ok' => true, 'status' => $response->status(), 'body' => $body, 'error' => null];
                }

                $error = mb_substr($response->body(), 0, 1000);

                if ($bizCode === 19411 || str_contains(strtolower((string) ($body['message'] ?? '')), 'rate limit')) {
                    if ($attempt < 3) {
                        usleep(1_200_000 * $attempt);

                        continue;
                    }
                }

                return ['ok' => false, 'status' => $response->status(), 'body' => $body, 'error' => $error];
            } catch (Throwable $exception) {
                $error = $exception->getMessage();

                if ($attempt < 3) {
                    usleep(500_000 * $attempt);
                }
            }
        }

        return ['ok' => false, 'status' => null, 'body' => [], 'error' => $error];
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

                $row = $this->normalize($event);

                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null
     */
    private function normalize(array $event): ?array
    {
        $eventIdRaw = (string) ($event['eventId'] ?? '');
        $eventId = preg_replace('/^sr:match:/', '', $eventIdRaw) ?? '';
        $homeName = trim((string) ($event['homeTeamName'] ?? ''));
        $awayName = trim((string) ($event['awayTeamName'] ?? ''));
        $topic = trim((string) ($event['sport']['category']['tournament']['name'] ?? ''));
        $category = trim((string) ($event['sport']['category']['name'] ?? ''));
        $haystack = mb_strtolower($topic.' '.$category);

        if ($eventId === '' || $homeName === '' || $awayName === '') {
            return null;
        }

        if (preg_match('/simulated|\bsrl\b|esports|cyber|women|wnba|femenina|feminin|u1[6-9]|u2[0-3]/i', $haystack) === 1) {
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
        [$leagueName, $leagueCountry] = $this->leagueName($topic, $category);

        return [
            'provider_id' => "sportybet:basketball:{$eventId}",
            'sport' => 'basketball',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => 'scheduled',
            'minute' => null,
            'venue' => is_array($event['fixtureVenue'] ?? null)
                ? ($event['fixtureVenue']['name'] ?? null)
                : null,
            'league' => [
                'provider_id' => 'sportybet:basketball:tournament:'.$tournamentId,
                'name' => $leagueName,
                'short_name' => $leagueName,
                'country' => $leagueCountry,
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => $this->priority($haystack),
                'round' => null,
            ],
            'home' => [
                'provider_id' => 'sportybet:basketball:'.$homeId,
                'name' => $homeName,
                'short_name' => Str::limit($homeName, 30, ''),
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'sportybet:basketball:'.$awayId,
                'name' => $awayName,
                'short_name' => Str::limit($awayName, 30, ''),
                'logo' => null,
            ],
            'home_score' => null,
            'away_score' => null,
            'raw' => [
                'source' => 'sportybet',
                'sport' => 'basketball',
                'event_id' => $eventIdRaw,
                'game_id' => $event['gameId'] ?? null,
                'category' => $category ?: null,
                'tournament_id' => $tournamentIdRaw ?: null,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function leagueName(string $topic, string $category): array
    {
        $normalized = strtolower($topic);
        $name = match (true) {
            $normalized === 'bbl' => 'German BBL',
            in_array($normalized, ['lnb elite', 'lnb'], true) => 'LNB',
            default => $topic !== '' ? $topic : ($category !== '' ? $category : 'Basketball'),
        };
        $country = match (true) {
            str_contains($normalized, 'bbl') => 'Germany',
            in_array($normalized, ['lnb elite', 'lnb'], true) => 'France',
            default => null,
        };

        return [$name, $country];
    }

    private function priority(string $haystack): int
    {
        return match (true) {
            str_contains($haystack, 'euroleague') => 2,
            str_contains($haystack, 'eurocup') => 3,
            str_contains($haystack, 'champions league'),
            str_contains($haystack, 'fiba europe cup') => 4,
            str_contains($haystack, 'nbl'),
            str_contains($haystack, 'bbl'),
            str_contains($haystack, 'lnb'),
            str_contains($haystack, 'plk'),
            str_contains($haystack, 'acb') => 5,
            default => 6,
        };
    }
}
