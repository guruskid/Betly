<?php

namespace App\Services\Football;

use App\Models\SportsApiLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApiFootballProvider implements FootballProvider
{
    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly string $baseUrl = '',
        private readonly int $timeout = 15,
        private readonly int $retryTimes = 2,
        private readonly int $cacheTtl = 900,
    ) {}

    public function name(): string
    {
        return 'api-football';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function fixturesByDate(string $date): array
    {
        return $this->fixturesForDate($date);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fixturesForDate(string $date, ?int $cacheTtl = null): array
    {
        $payload = $this->get(
            '/fixtures',
            ['date' => $date, 'timezone' => config('app.timezone')],
            $cacheTtl,
        );

        return $this->normalizeFixtures($payload);
    }

    public function liveFixtures(): array
    {
        return $this->liveFixturesFresh();
    }

    /**
     * Live scores change every minute, so the short-lived cache keeps the
     * supplement sync from hammering the daily quota.
     *
     * @return array<int, array<string, mixed>>
     */
    public function liveFixturesFresh(int $cacheTtl = 90): array
    {
        $payload = $this->get('/fixtures', ['live' => 'all'], $cacheTtl, true);

        return $this->normalizeFixtures($payload);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fixturesByLeague(
        int $leagueProviderId,
        int $season,
        ?string $from = null,
        ?string $to = null,
        ?int $cacheTtl = null,
    ): array {
        $query = ['league' => $leagueProviderId, 'season' => $season];

        if ($from !== null) {
            $query['from'] = $from;
        }

        if ($to !== null) {
            $query['to'] = $to;
        }

        $payload = $this->get('/fixtures', $query, $cacheTtl);

        return $this->normalizeFixtures($payload);
    }

    public function leagues(): array
    {
        $payload = $this->get('/leagues', ['current' => 'true']);

        return is_array($payload['response'] ?? null) ? $payload['response'] : [];
    }

    public function standings(int $leagueProviderId, int $season): array
    {
        $payload = $this->get('/standings', ['league' => $leagueProviderId, 'season' => $season]);

        return is_array($payload['response'] ?? null) ? $payload['response'] : [];
    }

    public function injuries(int $fixtureProviderId): array
    {
        $payload = $this->get('/injuries', ['fixture' => $fixtureProviderId]);

        return is_array($payload['response'] ?? null) ? $payload['response'] : [];
    }

    public function fixtureStatistics(int $fixtureProviderId): ?array
    {
        $payload = $this->get('/fixtures/statistics', ['fixture' => $fixtureProviderId]);

        return $payload;
    }

    public function odds(int $fixtureProviderId): ?array
    {
        $payload = $this->get('/odds', ['fixture' => $fixtureProviderId]);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query = [], ?int $cacheTtl = null, bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $cacheKey = 'football:api:'.md5($endpoint.serialize($query));
        $ttl = $cacheTtl ?? $this->cacheTtl;

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, $ttl, function () use ($endpoint, $query): array {
            $started = microtime(true);
            $statusCode = null;
            $response = null;
            $error = null;

            try {
                $response = $this->client()->get($endpoint, $query);
                $statusCode = $response->status();
                $payload = $response->json() ?? [];
                $success = $response->successful();

                if (! $success) {
                    $error = $response->body();
                }
            } catch (Throwable $exception) {
                $success = false;
                $payload = [];
                $error = $exception->getMessage();
                Log::warning('Football API request failed', ['endpoint' => $endpoint, 'error' => $error]);
            }

            SportsApiLog::create([
                'provider' => $this->name(),
                'endpoint' => $endpoint,
                'method' => 'GET',
                'status_code' => $statusCode,
                'success' => $success,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'request_payload' => $query,
                'response_excerpt' => $this->excerpt($response?->body()),
                'error' => $error,
            ]);

            return is_array($payload) ? $payload : [];
        });
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withHeaders(['x-apisports-key' => $this->apiKey])
            ->acceptJson()
            ->timeout($this->timeout)
            ->retry($this->retryTimes, 300, throw: false);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function normalizeFixtures(array $payload): array
    {
        $rows = $payload['response'] ?? [];

        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(function (array $row): array {
            $fixture = $row['fixture'] ?? [];
            $league = $row['league'] ?? [];
            $teams = $row['teams'] ?? [];
            $goals = $row['goals'] ?? [];
            $score = $row['score'] ?? [];

            return [
                'provider_id' => (string) ($fixture['id'] ?? ''),
                'kickoff_at' => $fixture['date'] ?? null,
                'timezone' => $fixture['timezone'] ?? null,
                'status_short' => $fixture['status']['short'] ?? 'NS',
                'minute' => $fixture['status']['elapsed'] ?? null,
                'venue' => $fixture['venue']['name'] ?? null,
                'league' => [
                    'provider_id' => (string) ($league['id'] ?? ''),
                    'name' => $league['name'] ?? 'Unknown league',
                    'country' => $league['country'] ?? null,
                    'logo' => $league['logo'] ?? null,
                    'season' => $league['season'] ?? null,
                    'round' => $league['round'] ?? null,
                ],
                'home' => [
                    'provider_id' => (string) ($teams['home']['id'] ?? ''),
                    'name' => $teams['home']['name'] ?? 'Home',
                    'logo' => $teams['home']['logo'] ?? null,
                ],
                'away' => [
                    'provider_id' => (string) ($teams['away']['id'] ?? ''),
                    'name' => $teams['away']['name'] ?? 'Away',
                    'logo' => $teams['away']['logo'] ?? null,
                ],
                'goals' => [
                    'home' => $goals['home'] ?? null,
                    'away' => $goals['away'] ?? null,
                ],
                'half_time' => [
                    'home' => $score['halftime']['home'] ?? null,
                    'away' => $score['halftime']['away'] ?? null,
                ],
                'raw' => $row,
            ];
        }, $rows));
    }

    private function excerpt(?string $body): ?string
    {
        if ($body === null) {
            return null;
        }

        return mb_substr($body, 0, 2000);
    }
}
