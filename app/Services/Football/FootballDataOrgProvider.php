<?php

namespace App\Services\Football;

use App\Models\SportsApiLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * football-data.org v4 provider.
 *
 * Chosen as the primary live provider because it returns complete, consistent
 * fixture and result data for the major competitions (including the Champions
 * League on the free tier), which gives the model cleaner historical labels
 * than the public TheSportsDB feed. Historical training rows still come from
 * Football-Data.co.uk, which includes closing odds across many divisions.
 */
class FootballDataOrgProvider implements FootballProvider
{
    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly string $baseUrl = 'https://api.football-data.org/v4',
        private readonly int $timeout = 15,
        private readonly int $retryTimes = 2,
        private readonly int $cacheTtl = 900,
    ) {}

    public function name(): string
    {
        return 'football-data-org';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function fixturesByDate(string $date): array
    {
        $payload = $this->get('/matches', ['date' => $date]);

        return $this->normalizeMatches($payload['matches'] ?? []);
    }

    public function liveFixtures(): array
    {
        $payload = $this->get('/matches', ['date' => now()->toDateString()]);

        return array_values(array_filter(
            $this->normalizeMatches($payload['matches'] ?? []),
            fn (array $fixture): bool => in_array($fixture['status_short'], ['LIVE', 'HT'], true),
        ));
    }

    public function leagues(): array
    {
        $payload = $this->get('/competitions');

        $competitions = $payload['competitions'] ?? [];

        if (! is_array($competitions)) {
            return [];
        }

        return array_values(array_map(fn (array $competition): array => [
            'provider_id' => (string) ($competition['code'] ?? $competition['id'] ?? ''),
            'name' => $competition['name'] ?? 'Unknown competition',
            'country' => $competition['area']['name'] ?? null,
            'logo' => $competition['emblem'] ?? null,
        ], array_filter($competitions, 'is_array')));
    }

    public function standings(int $leagueProviderId, int $season): array
    {
        // football-data.org takes competition codes, not numeric ids. Callers
        // that have the code can use the provider directly; the generic
        // interface keeps its existing numeric shape.
        return [];
    }

    public function injuries(int $fixtureProviderId): array
    {
        return [];
    }

    public function fixtureStatistics(int $fixtureProviderId): ?array
    {
        return null;
    }

    public function odds(int $fixtureProviderId): ?array
    {
        return null;
    }

    /**
     * @param  array<int, mixed>  $matches
     * @return array<int, array<string, mixed>>
     */
    private function normalizeMatches(array $matches): array
    {
        $fixtures = [];

        foreach ($matches as $match) {
            if (! is_array($match)) {
                continue;
            }

            $fixture = $this->normalizeMatch($match);

            if ($fixture !== null) {
                $fixtures[] = $fixture;
            }
        }

        return $fixtures;
    }

    /**
     * @param  array<string, mixed>  $match
     * @return array<string, mixed>|null
     */
    private function normalizeMatch(array $match): ?array
    {
        $id = $match['id'] ?? null;
        $competition = $match['competition'] ?? [];
        $home = $match['homeTeam'] ?? [];
        $away = $match['awayTeam'] ?? [];
        $code = (string) ($competition['code'] ?? $competition['id'] ?? '');
        $seasonStart = isset($match['season']['startDate'])
            ? (int) substr((string) $match['season']['startDate'], 0, 4)
            : (int) config('football.season');

        if (! $id || $code === '' || blank($home['name'] ?? null) || blank($away['name'] ?? null)) {
            return null;
        }

        $fullTime = $match['score']['fullTime'] ?? [];
        $halfTime = $match['score']['halfTime'] ?? [];
        $status = (string) ($match['status'] ?? 'SCHEDULED');

        return [
            'provider_id' => 'football-data-org:'.$code.':'.$id,
            'kickoff_at' => $match['utcDate'] ?? null,
            'timezone' => 'UTC',
            'status_short' => $this->statusShort($status),
            'minute' => null,
            'venue' => null,
            'league' => [
                'provider_id' => 'football-data-org:'.$code.':'.$seasonStart,
                'name' => $competition['name'] ?? 'Unknown competition',
                'country' => $match['area']['name'] ?? null,
                'logo' => $competition['emblem'] ?? null,
                'season' => $seasonStart,
                'round' => isset($match['matchday']) ? 'Matchday '.$match['matchday'] : null,
            ],
            'home' => [
                'provider_id' => (string) ($home['id'] ?? ''),
                'name' => $home['name'],
                'logo' => $home['crest'] ?? null,
            ],
            'away' => [
                'provider_id' => (string) ($away['id'] ?? ''),
                'name' => $away['name'],
                'logo' => $away['crest'] ?? null,
            ],
            'goals' => [
                'home' => is_numeric($fullTime['home'] ?? null) ? (int) $fullTime['home'] : null,
                'away' => is_numeric($fullTime['away'] ?? null) ? (int) $fullTime['away'] : null,
            ],
            'half_time' => [
                'home' => is_numeric($halfTime['home'] ?? null) ? (int) $halfTime['home'] : null,
                'away' => is_numeric($halfTime['away'] ?? null) ? (int) $halfTime['away'] : null,
            ],
            'raw' => [
                'source' => 'football-data.org',
                'competition' => $code,
                'status' => $status,
                'matchday' => $match['matchday'] ?? null,
                'stage' => $match['stage'] ?? null,
                'group' => $match['group'] ?? null,
            ],
        ];
    }

    private function statusShort(string $status): string
    {
        return match (strtoupper($status)) {
            'IN_PLAY' => 'LIVE',
            'PAUSED' => 'HT',
            'FINISHED', 'AWARDED' => 'FT',
            'POSTPONED', 'SUSPENDED' => 'PST',
            'CANCELLED' => 'CANC',
            default => 'NS',
        };
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query = []): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $cacheKey = 'football:football-data-org:'.md5($endpoint.serialize($query));

        return Cache::remember($cacheKey, $this->cacheTtl, function () use ($endpoint, $query): array {
            $started = microtime(true);
            $statusCode = null;
            $response = null;
            $error = null;
            $success = false;
            $payload = [];

            try {
                $response = $this->client()->get($endpoint, $query);
                $statusCode = $response->status();
                $payload = $response->json() ?? [];
                $success = $response->successful() && is_array($payload);

                if (! $success) {
                    $error = $response->body();
                }
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
                Log::warning('football-data.org request failed', ['endpoint' => $endpoint, 'error' => $error]);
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
            ->withHeaders(['X-Auth-Token' => (string) $this->apiKey])
            ->acceptJson()
            ->timeout($this->timeout)
            ->retry($this->retryTimes, 300, throw: false);
    }

    private function excerpt(?string $body): ?string
    {
        return $body === null ? null : mb_substr($body, 0, 2000);
    }
}
