<?php

namespace App\Services\Football;

use App\Models\SportsApiLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TheSportsDbProvider implements FootballProvider
{
    private const SPORT = 'Soccer';

    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly string $baseUrl = '',
        private readonly int $timeout = 15,
        private readonly int $retryTimes = 2,
        private readonly int $cacheTtl = 900,
    ) {}

    public function name(): string
    {
        return 'thesportsdb';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function fixturesByDate(string $date): array
    {
        $payload = $this->get('eventsday.php', ['d' => $date, 's' => self::SPORT]);

        return $this->normalizeEvents($payload['events'] ?? []);
    }

    public function liveFixtures(): array
    {
        $payload = $this->get('livescore.php', ['s' => self::SPORT]);

        return $this->normalizeEvents($payload['livescore'] ?? []);
    }

    public function leagues(): array
    {
        $payload = $this->get('all_leagues.php');

        $leagues = $payload['leagues'] ?? [];

        if (! is_array($leagues)) {
            return [];
        }

        return array_values(array_filter(
            $leagues,
            fn (array $league): bool => ($league['strSport'] ?? null) === self::SPORT,
        ));
    }

    public function standings(int $leagueProviderId, int $season): array
    {
        foreach ($this->seasonLabels($season) as $label) {
            $payload = $this->get('lookuptable.php', ['l' => $leagueProviderId, 's' => $label]);

            if (is_array($payload['table'] ?? null) && $payload['table'] !== []) {
                return $payload['table'];
            }
        }

        return [];
    }

    public function injuries(int $fixtureProviderId): array
    {
        // TheSportsDB does not publish an injury feed.
        return [];
    }

    public function fixtureStatistics(int $fixtureProviderId): ?array
    {
        if ($fixtureProviderId <= 0) {
            return null;
        }

        $payload = $this->get('lookupeventstats.php', ['id' => $fixtureProviderId]);

        return is_array($payload['eventstats'] ?? null) && $payload['eventstats'] !== []
            ? $payload
            : null;
    }

    public function odds(int $fixtureProviderId): ?array
    {
        // TheSportsDB does not publish betting odds.
        return null;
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

        $cacheKey = 'football:thesportsdb:'.md5($endpoint.serialize($query));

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
                Log::warning('TheSportsDB request failed', ['endpoint' => $endpoint, 'error' => $error]);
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
        return Http::baseUrl(rtrim($this->baseUrl, '/').'/'.trim((string) $this->apiKey))
            ->acceptJson()
            ->timeout($this->timeout)
            ->retry($this->retryTimes, 300, throw: false);
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeEvents(array $rows): array
    {
        $fixtures = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $fixture = $this->normalizeEvent($row);

            if ($fixture !== null) {
                $fixtures[] = $fixture;
            }
        }

        return $fixtures;
    }

    /**
     * Normalises both the `eventsday` event shape and the `livescore` shape.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function normalizeEvent(array $row): ?array
    {
        $providerId = (string) ($row['idEvent'] ?? '');
        $homeId = (string) ($row['idHomeTeam'] ?? '');
        $awayId = (string) ($row['idAwayTeam'] ?? '');

        if ($providerId === '' || $homeId === '' || $awayId === '') {
            return null;
        }

        return [
            'provider_id' => $providerId,
            'kickoff_at' => $this->kickoffAt($row),
            'timezone' => 'UTC',
            'status_short' => $this->statusShort($row),
            'minute' => $this->minute($row),
            'venue' => filled($row['strVenue'] ?? null) ? $row['strVenue'] : null,
            'league' => [
                'provider_id' => (string) ($row['idLeague'] ?? ''),
                'name' => $row['strLeague'] ?? 'Unknown league',
                'country' => filled($row['strCountry'] ?? null) ? $row['strCountry'] : null,
                'logo' => filled($row['strLeagueBadge'] ?? null) ? $row['strLeagueBadge'] : null,
                'season' => $this->seasonStartYear($row['strSeason'] ?? null),
                'round' => $this->round($row),
            ],
            'home' => [
                'provider_id' => $homeId,
                'name' => $row['strHomeTeam'] ?? 'Home',
                'logo' => filled($row['strHomeTeamBadge'] ?? null) ? $row['strHomeTeamBadge'] : null,
            ],
            'away' => [
                'provider_id' => $awayId,
                'name' => $row['strAwayTeam'] ?? 'Away',
                'logo' => filled($row['strAwayTeamBadge'] ?? null) ? $row['strAwayTeamBadge'] : null,
            ],
            'goals' => [
                'home' => $this->score($row['intHomeScore'] ?? null),
                'away' => $this->score($row['intAwayScore'] ?? null),
            ],
            'half_time' => [
                'home' => null,
                'away' => null,
            ],
            'raw' => $row,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function kickoffAt(array $row): ?string
    {
        $timestamp = $row['strTimestamp'] ?? null;

        if (filled($timestamp)) {
            return Carbon::parse((string) $timestamp, 'UTC')->toIso8601String();
        }

        $date = $row['dateEvent'] ?? null;

        if (! filled($date)) {
            return null;
        }

        $time = filled($row['strTime'] ?? null) ? (string) $row['strTime'] : '00:00:00';

        return Carbon::parse("{$date} {$time}", 'UTC')->toIso8601String();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function statusShort(array $row): string
    {
        if (($row['strPostponed'] ?? null) === 'yes') {
            return 'PST';
        }

        return (string) ($row['strStatus'] ?? 'NS');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function minute(array $row): ?int
    {
        $progress = $row['strProgress'] ?? null;

        return is_numeric($progress) ? (int) $progress : null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function round(array $row): ?string
    {
        $round = $row['intRound'] ?? $row['strGroup'] ?? null;

        if (! filled($round) || (string) $round === '0') {
            return null;
        }

        return (string) $round;
    }

    private function seasonStartYear(?string $season): ?int
    {
        if (! filled($season)) {
            return null;
        }

        return preg_match('/(\d{4})/', $season, $matches) === 1
            ? (int) $matches[1]
            : null;
    }

    /**
     * @return array<int, string>
     */
    private function seasonLabels(int $season): array
    {
        return array_values(array_unique([
            $season.'-'.($season + 1),
            (string) $season,
            ($season - 1).'-'.$season,
        ]));
    }

    private function score(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function excerpt(?string $body): ?string
    {
        if ($body === null) {
            return null;
        }

        return mb_substr($body, 0, 2000);
    }
}
