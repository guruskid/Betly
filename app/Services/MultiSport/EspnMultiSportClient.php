<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Public ESPN site API reader for the non-football sports Betly covers.
 *
 * The host is keyless. Basketball and ice hockey expose one event per game;
 * tennis groups individual matches inside each tournament event.
 */
class EspnMultiSportClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout = 20,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function leagues(string $sport): array
    {
        return array_values((array) config("betly.multi_sport.espn.leagues.{$sport}", []));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function eventsForDate(string $sport, array $league, CarbonInterface $date): array
    {
        $path = trim((string) ($league['path'] ?? ''), '/');

        if ($path === '') {
            return [];
        }

        $payload = $this->get($path, $date->format('Ymd'));

        if ($payload === []) {
            return [];
        }

        if ($sport === 'tennis') {
            return $this->normalizeTennis($sport, $league, $date, $payload);
        }

        return $this->normalizeTeamSport($sport, $league, $date, $payload);
    }

    /**
     * @param  array<string, mixed>  $league
     * @return array<int, array<string, mixed>>
     */
    private function normalizeTeamSport(string $sport, array $league, CarbonInterface $date, array $payload): array
    {
        $rows = [];

        foreach ((array) ($payload['events'] ?? []) as $event) {
            if (! is_array($event)) {
                continue;
            }

            $eventId = (string) ($event['id'] ?? '');
            $competition = is_array($event['competitions'][0] ?? null) ? $event['competitions'][0] : [];
            $competitors = (array) ($competition['competitors'] ?? []);
            $kickoff = $this->carbon($event['date'] ?? $competition['date'] ?? null);

            if ($eventId === '' || $kickoff === null || count($competitors) < 2) {
                continue;
            }

            $home = null;
            $away = null;

            foreach ($competitors as $competitor) {
                if (! is_array($competitor)) {
                    continue;
                }

                $team = is_array($competitor['team'] ?? null) ? $competitor['team'] : [];
                $teamId = (string) ($team['id'] ?? '');
                $name = trim((string) ($team['displayName'] ?? $team['name'] ?? ''));

                if ($teamId === '' || $name === '') {
                    continue;
                }

                $side = $competitor['homeAway'] ?? null;
                $parsed = [
                    'provider_id' => "espn:{$sport}:{$teamId}",
                    'name' => $name,
                    'short_name' => (string) ($team['abbreviation'] ?? $team['shortDisplayName'] ?? $name),
                    'logo' => $team['logo'] ?? null,
                    'score' => is_numeric($competitor['score'] ?? null) ? (int) $competitor['score'] : null,
                ];

                if ($side === 'home') {
                    $home = $parsed;
                } elseif ($side === 'away') {
                    $away = $parsed;
                }
            }

            if ($home === null || $away === null || $this->isPlaceholder($home['name']) || $this->isPlaceholder($away['name'])) {
                continue;
            }

            $status = $this->mapStatus($competition['status']['type'] ?? $event['status']['type'] ?? []);
            $hasScore = in_array($status, ['finished', 'live', 'halftime'], true);

            $rows[] = $this->row([
                'provider_id' => "espn:{$sport}:{$league['key']}:{$eventId}",
                'sport' => $sport,
                'kickoff_at' => $kickoff->copy()->utc()->toIso8601String(),
                'status' => $status,
                'minute' => $this->intOrNull($competition['status']['period'] ?? $event['status']['period'] ?? null),
                'venue' => $competition['venue']['fullName'] ?? $event['venue']['fullName'] ?? null,
                'league' => [
                    'provider_id' => "espn:{$sport}:{$league['key']}",
                    'name' => (string) $league['name'],
                    'short_name' => (string) ($league['short_name'] ?? $league['name']),
                    'country' => $league['country'] ?? null,
                    'logo' => null,
                    'season' => $this->season($event['season']['year'] ?? null, $kickoff),
                    'priority' => (int) ($league['priority'] ?? 10),
                    'round' => $event['shortName'] ?? $event['name'] ?? null,
                ],
                'home' => $home,
                'away' => $away,
                'home_score' => $hasScore ? $home['score'] : null,
                'away_score' => $hasScore ? $away['score'] : null,
                'raw' => [
                    'source' => 'espn',
                    'sport' => $sport,
                    'league' => $league['key'],
                    'event_id' => $eventId,
                    'event_name' => $event['name'] ?? null,
                ],
            ]);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $league
     * @return array<int, array<string, mixed>>
     */
    private function normalizeTennis(string $sport, array $league, CarbonInterface $date, array $payload): array
    {
        $rows = [];

        foreach ((array) ($payload['events'] ?? []) as $event) {
            if (! is_array($event)) {
                continue;
            }

            $tournament = (string) ($event['shortName'] ?? $event['name'] ?? $league['name']);
            $leagueKey = (string) ($league['key'] ?? '');

            foreach ((array) ($event['groupings'] ?? []) as $grouping) {
                if (! is_array($grouping)) {
                    continue;
                }

                $groupSlug = strtolower((string) ($grouping['grouping']['slug'] ?? ''));

                if ($groupSlug !== '' && ! str_contains($groupSlug, 'singles')) {
                    continue;
                }

                if ($leagueKey === 'atp' && str_contains($groupSlug, 'womens')) {
                    continue;
                }

                if ($leagueKey === 'wta' && str_contains($groupSlug, 'mens')) {
                    continue;
                }

                foreach ((array) ($grouping['competitions'] ?? []) as $competition) {
                    if (! is_array($competition)) {
                        continue;
                    }

                    $competitionId = (string) ($competition['id'] ?? '');
                    $kickoff = $this->carbon($competition['date'] ?? $competition['startDate'] ?? $event['date'] ?? null);
                    $competitors = (array) ($competition['competitors'] ?? []);

                    if ($competitionId === '' || $kickoff === null || count($competitors) < 2) {
                        continue;
                    }

                    $home = null;
                    $away = null;

                    foreach ($competitors as $competitor) {
                        if (! is_array($competitor)) {
                            continue;
                        }

                        $athlete = is_array($competitor['athlete'] ?? null) ? $competitor['athlete'] : [];
                        $athleteId = (string) ($competitor['id'] ?? $athlete['id'] ?? '');
                        $name = trim((string) ($athlete['displayName'] ?? $athlete['fullName'] ?? ''));

                        if ($athleteId === '' || $name === '') {
                            continue;
                        }

                        $sets = $this->tennisSets($competitor);

                        $parsed = [
                            'provider_id' => "espn:{$sport}:{$athleteId}",
                            'name' => $name,
                            'short_name' => (string) ($athlete['shortName'] ?? $name),
                            'logo' => $athlete['flag']['href'] ?? null,
                            'score' => $sets,
                            'linescores' => $this->tennisLinescores($competitor),
                        ];

                        if (($competitor['homeAway'] ?? null) === 'home') {
                            $home = $parsed;
                        } elseif (($competitor['homeAway'] ?? null) === 'away') {
                            $away = $parsed;
                        }
                    }

                    if ($home === null || $away === null || $this->isPlaceholder($home['name']) || $this->isPlaceholder($away['name'])) {
                        continue;
                    }

                    $status = $this->mapStatus($competition['status']['type'] ?? []);
                    $hasScore = in_array($status, ['finished', 'live', 'halftime'], true);
                    $round = $competition['round']['displayName'] ?? null;
                    $groupName = $grouping['grouping']['displayName'] ?? $competition['type']['text'] ?? null;

                    $homeLinescores = is_array($home['linescores'] ?? null) ? $home['linescores'] : [];
                    $awayLinescores = is_array($away['linescores'] ?? null) ? $away['linescores'] : [];
                    $setScores = [];
                    $setCount = min(count($homeLinescores), count($awayLinescores));

                    for ($setIndex = 0; $setIndex < $setCount; $setIndex++) {
                        $setScores[] = [$homeLinescores[$setIndex], $awayLinescores[$setIndex]];
                    }

                    $tennisStats = $setScores !== [] ? [
                        'set_scores' => $setScores,
                        'home_games' => array_sum(array_column($setScores, 0)),
                        'away_games' => array_sum(array_column($setScores, 1)),
                        'total_games' => array_sum(array_map(fn (array $set): int => $set[0] + $set[1], $setScores)),
                    ] : null;

                    $rows[] = $this->row([
                        'provider_id' => "espn:{$sport}:{$league['key']}:{$competitionId}",
                        'sport' => $sport,
                        'kickoff_at' => $kickoff->copy()->utc()->toIso8601String(),
                        'status' => $status,
                        'minute' => null,
                        'venue' => $competition['venue']['fullName'] ?? null,
                        'league' => [
                            'provider_id' => "espn:{$sport}:{$league['key']}",
                            'name' => (string) $league['name'],
                            'short_name' => (string) ($league['short_name'] ?? $league['name']),
                            'country' => $league['country'] ?? null,
                            'logo' => null,
                            'season' => $this->season($event['season']['year'] ?? null, $kickoff),
                            'priority' => (int) ($league['priority'] ?? 10),
                            'round' => trim(implode(' · ', array_filter([$tournament, $round, $groupName]))),
                        ],
                        'home' => $home,
                        'away' => $away,
                        'home_score' => $hasScore ? $home['score'] : null,
                        'away_score' => $hasScore ? $away['score'] : null,
                        'raw' => array_filter([
                            'source' => 'espn',
                            'sport' => $sport,
                            'league' => $league['key'],
                            'event_id' => $competitionId,
                            'tournament' => $tournament,
                            'tennis_stats' => $tennisStats,
                        ], fn (mixed $value): bool => $value !== null),
                    ]);
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $competitor
     */
    private function tennisSets(array $competitor): ?int
    {
        $linescores = (array) ($competitor['linescores'] ?? []);

        if ($linescores !== []) {
            return count(array_filter($linescores, fn ($set): bool => is_array($set) && ($set['winner'] ?? false) === true));
        }

        if (($competitor['winner'] ?? null) === true) {
            return 1;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $competitor
     * @return array<int, int>
     */
    private function tennisLinescores(array $competitor): array
    {
        $games = [];

        foreach ((array) ($competitor['linescores'] ?? []) as $set) {
            if (! is_array($set)) {
                continue;
            }

            $value = $set['value'] ?? $set['displayValue'] ?? null;

            if (is_numeric($value)) {
                $games[] = (int) $value;
            }
        }

        return $games;
    }

    private function isPlaceholder(string $name): bool
    {
        return in_array(strtoupper(trim($name)), ['TBD', 'TBA', 'TBC', ''], true);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function row(array $row): array
    {
        return $row;
    }

    /**
     * Fetch the full event summary for a finished fixture (box score stats).
     *
     * @param  array<string, mixed>  $league
     * @return array<string, mixed>
     */
    public function eventSummary(string $sport, array $league, string $eventId): array
    {
        $path = trim((string) ($league['path'] ?? ''), '/');

        if ($path === '' || $eventId === '') {
            return [];
        }

        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $payload = [];
        $error = null;

        try {
            $response = $this->client()->get($path.'/summary', ['event' => $eventId]);
            $statusCode = $response->status();
            $success = $response->successful();
            $payload = is_array($response->json()) ? $response->json() : [];

            if (! $success) {
                $error = mb_substr($response->body(), 0, 1000);
            }
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            Log::warning('ESPN multi-sport summary request failed', [
                'sport' => $sport,
                'path' => $path,
                'event' => $eventId,
                'error' => $error,
            ]);
        }

        SportsApiLog::create([
            'provider' => 'espn',
            'endpoint' => $path.'/summary',
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => ['event' => $eventId],
            'response_excerpt' => null,
            'error' => $error,
        ]);

        return $success ? $payload : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path, string $date): array
    {
        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $payload = [];
        $error = null;

        try {
            $response = $this->client()->get($path.'/scoreboard', ['dates' => $date]);
            $statusCode = $response->status();
            $success = $response->successful();
            $payload = is_array($response->json()) ? $response->json() : [];

            if (! $success) {
                $error = mb_substr($response->body(), 0, 1000);
            }
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            Log::warning('ESPN multi-sport request failed', ['path' => $path, 'date' => $date, 'error' => $error]);
        }

        SportsApiLog::create([
            'provider' => 'espn',
            'endpoint' => $path.'/scoreboard',
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => ['dates' => $date],
            'response_excerpt' => null,
            'error' => $error,
        ]);

        return $success ? $payload : [];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->acceptJson()
            ->withHeaders(['User-Agent' => 'Betly Sports Sync/1.0'])
            ->connectTimeout(8)
            ->timeout($this->timeout)
            ->retry(2, 250, throw: false);
    }

    /**
     * @param  array<string, mixed>  $statusType
     */
    private function mapStatus(array $statusType): string
    {
        $name = strtoupper((string) ($statusType['name'] ?? ''));
        $state = strtolower((string) ($statusType['state'] ?? ''));
        $completed = (bool) ($statusType['completed'] ?? false);

        if ($completed || str_contains($name, 'FINAL')) {
            return 'finished';
        }

        if (str_contains($name, 'POSTPONED')) {
            return 'postponed';
        }

        if (str_contains($name, 'CANCELED') || str_contains($name, 'CANCELLED')) {
            return 'cancelled';
        }

        if (str_contains($name, 'HALFTIME') || str_contains($name, 'HALF_TIME')) {
            return 'halftime';
        }

        if ($state === 'in' || str_contains($name, 'IN_PROGRESS') || str_contains($name, 'LIVE')) {
            return 'live';
        }

        return 'scheduled';
    }

    private function carbon(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function season(mixed $value, Carbon $fallback): int
    {
        return is_numeric($value) ? (int) $value : $fallback->year;
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
