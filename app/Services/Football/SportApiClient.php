<?php

namespace App\Services\Football;

use App\Models\SportsApiLog;
use App\Services\ProviderCircuitBreaker;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SportAPI football coverage: fixtures, confirmed lineups and match statistics.
 *
 * It is an enrichment provider, not the live fixture/odds source. Requests are
 * cached and guarded by the shared circuit breaker so a SportAPI outage can
 * never stop prediction generation.
 */
class SportApiClient
{
    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly string $baseUrl = '',
        private readonly int $timeout = 15,
        private readonly int $retryTimes = 1,
        private readonly int $cacheTtl = 600,
        private readonly ProviderCircuitBreaker $circuitBreaker = new ProviderCircuitBreaker,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fixturesByDate(string $date, ?int $ttl = null): array
    {
        $payload = $this->get("/fixtures/date/{$date}", $ttl);

        return is_array($payload['data'] ?? null) ? $payload['data'] : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function leagues(): array
    {
        $payload = $this->get('/leagues');
        $groups = $payload['data'] ?? [];

        if (! is_array($groups)) {
            return [];
        }

        $leagues = [];

        foreach ($groups as $group) {
            if (! is_array($group)) {
                continue;
            }

            foreach ((array) ($group['leagues'] ?? []) as $league) {
                if (! is_array($league) || blank($league['name'] ?? null)) {
                    continue;
                }

                $leagues[] = [
                    'provider_id' => (string) ($league['id'] ?? ''),
                    'name' => (string) $league['name'],
                    'country' => $group['country'] ?? ($league['geo'] ?? null),
                    'logo' => null,
                ];
            }
        }

        return $leagues;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function standings(int $leagueId): array
    {
        $payload = $this->get("/standings/{$leagueId}");

        return is_array($payload['data'] ?? null) ? $payload['data'] : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fixture(int $fixtureId): ?array
    {
        $payload = $this->get("/fixtures/{$fixtureId}");

        return is_array($payload['fixture'] ?? null) ? $payload['fixture'] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lineups(int $fixtureId): ?array
    {
        $payload = $this->get("/fixtures/{$fixtureId}/lineups");

        if (($payload['available'] ?? false) !== true || ! is_array($payload['data'] ?? null)) {
            return null;
        }

        return $payload['data'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function statistics(int $fixtureId): ?array
    {
        $payload = $this->get("/fixtures/{$fixtureId}/stats");

        if (($payload['available'] ?? false) !== true || ! is_array($payload['data'] ?? null)) {
            return null;
        }

        return $payload['data'];
    }

    /**
     * Resolve the SportAPI fixture for one of our fixtures by club names and
     * kick-off time. SportAPI uses Central European match dates, so the lookup
     * is keyed by the Berlin calendar day rather than the UTC one.
     *
     * @return array<string, mixed>|null
     */
    public function findFixture(string $homeTeam, string $awayTeam, Carbon $kickoff): ?array
    {
        $date = $kickoff->copy()->setTimezone('Europe/Berlin')->toDateString();

        foreach ($this->fixturesByDate($date) as $row) {
            $home = (string) ($row['home_team'] ?? '');
            $away = (string) ($row['away_team'] ?? '');

            if (! TeamNameMatcher::matches($home, $homeTeam) || ! TeamNameMatcher::matches($away, $awayTeam)) {
                continue;
            }

            $sportKickoff = isset($row['kickoff_utc'])
                ? Carbon::parse((string) $row['kickoff_utc'])->utc()
                : null;

            if ($sportKickoff !== null && abs($sportKickoff->diffInMinutes($kickoff->copy()->utc())) > 180) {
                continue;
            }

            return $row;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $endpoint, ?int $ttl = null): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $cacheKey = 'football:sportapi:'.md5($endpoint);
        $cached = Cache::get($cacheKey);

        // Never cache a failed request. A transient DNS/network error should
        // not blind the enrichment pipeline for the whole cache window.
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $result = $this->circuitBreaker->call('sportapi', fn (): array => $this->request($endpoint));
            Cache::put($cacheKey, $result, $ttl ?? $this->cacheTtl);

            return $result;
        } catch (Throwable $exception) {
            Log::warning('SportAPI request failed', ['endpoint' => $endpoint, 'error' => $exception->getMessage()]);

            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $endpoint): array
    {
        $started = microtime(true);
        $statusCode = null;
        $response = null;
        $error = null;
        $payload = [];
        $success = false;

        $attempts = max(1, min(3, $this->retryTimes + 1));

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = $this->client()->get($endpoint);
                $statusCode = $response->status();
                $payload = $response->json() ?? [];
                $success = $response->successful() && (($payload['success'] ?? false) === true);

                if (! $success) {
                    $error = mb_substr($response->body(), 0, 1000);
                }

                if ($success) {
                    break;
                }
            } catch (Throwable $exception) {
                $success = false;
                $payload = [];
                $error = $exception->getMessage();
            }

            if ($attempt < $attempts) {
                usleep(200_000);
            }
        }

        SportsApiLog::create([
            'provider' => 'sportapi',
            'endpoint' => $endpoint,
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => null,
            'response_excerpt' => $response ? mb_substr($response->body(), 0, 2000) : null,
            'error' => $error,
        ]);

        if (! $success) {
            // A missing lineup or statistic is a normal "not available" answer,
            // not a provider outage. Do not let those 4xx responses open the
            // shared circuit and block fixture/live sync for every endpoint.
            if (in_array($statusCode, [400, 404, 410, 422], true)) {
                return [];
            }

            throw new \RuntimeException('SportAPI responded with an error: '.($error ?? 'unknown error'));
        }

        return is_array($payload) ? $payload : [];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withHeaders(['X-Api-Key' => (string) $this->apiKey])
            ->acceptJson()
            ->timeout($this->timeout);
    }
}
