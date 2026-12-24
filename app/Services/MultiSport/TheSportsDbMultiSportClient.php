<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * TheSportsDB day feed for cricket and rugby fixtures and results.
 *
 * Uses the same keyed v1 endpoint as the football driver. Calls are paced by
 * the caller because the free tier enforces a request-rate window.
 */
class TheSportsDbMultiSportClient
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $baseUrl,
        private readonly int $timeout = 20,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function sportName(string $sport): ?string
    {
        $name = config("betly.multi_sport.thesportsdb.sports.{$sport}");

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function eventsForDate(string $sport, CarbonInterface $date): array
    {
        $sportName = $this->sportName($sport);

        if (! $this->isConfigured() || $sportName === null) {
            return [];
        }

        $payload = $this->get('eventsday.php', [
            'd' => $date->toDateString(),
            's' => $sportName,
        ]);

        $events = $payload['events'] ?? [];
        $rows = [];

        foreach (is_array($events) ? $events : [] as $event) {
            if (! is_array($event)) {
                continue;
            }

            $row = $this->normalize($sport, $event);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Fetch all events TheSportsDB exposes for one league season.
     *
     * @return array<int, array<string, mixed>>
     */
    public function seasonEvents(string $sport, int $leagueId, string $season): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $payload = $this->get('eventsseason.php', [
            'id' => $leagueId,
            's' => $season,
        ]);

        $events = $payload['events'] ?? [];
        $rows = [];

        foreach (is_array($events) ? $events : [] as $event) {
            if (! is_array($event)) {
                continue;
            }

            $row = $this->normalize($sport, $event);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null
     */
    private function normalize(string $sport, array $event): ?array
    {
        $eventId = trim((string) ($event['idEvent'] ?? ''));
        $homeName = trim((string) ($event['strHomeTeam'] ?? ''));
        $awayName = trim((string) ($event['strAwayTeam'] ?? ''));

        if ($eventId === '' || $homeName === '' || $awayName === '') {
            return null;
        }

        $kickoff = $this->kickoff($event);

        if ($kickoff === null) {
            return null;
        }

        $leagueId = trim((string) ($event['idLeague'] ?? ''));
        $leagueName = trim((string) ($event['strLeague'] ?? 'Unknown league'));
        $status = $this->mapStatus($event);
        $hasScore = in_array($status, ['finished', 'live', 'halftime'], true);

        return [
            'provider_id' => "thesportsdb:{$sport}:{$eventId}",
            'sport' => $sport,
            'kickoff_at' => $kickoff->copy()->utc()->toIso8601String(),
            'status' => $status,
            'minute' => null,
            'venue' => filled($event['strVenue'] ?? null) ? (string) $event['strVenue'] : null,
            'league' => [
                'provider_id' => "thesportsdb:{$sport}:".($leagueId !== '' ? $leagueId : str($leagueName)->slug()),
                'name' => $leagueName,
                'short_name' => $leagueName,
                'country' => filled($event['strCountry'] ?? null) ? (string) $event['strCountry'] : null,
                'logo' => filled($event['strLeagueBadge'] ?? null) ? (string) $event['strLeagueBadge'] : null,
                'season' => $this->season($event['strSeason'] ?? null, $kickoff),
                'priority' => 5,
                'round' => filled($event['intRound'] ?? null) ? (string) $event['intRound'] : null,
            ],
            'home' => [
                'provider_id' => 'thesportsdb:'.$sport.':'.(string) ($event['idHomeTeam'] ?? $homeName),
                'name' => $homeName,
                'short_name' => $homeName,
                'logo' => filled($event['strHomeTeamBadge'] ?? null) ? (string) $event['strHomeTeamBadge'] : null,
            ],
            'away' => [
                'provider_id' => 'thesportsdb:'.$sport.':'.(string) ($event['idAwayTeam'] ?? $awayName),
                'name' => $awayName,
                'short_name' => $awayName,
                'logo' => filled($event['strAwayTeamBadge'] ?? null) ? (string) $event['strAwayTeamBadge'] : null,
            ],
            'home_score' => $hasScore && is_numeric($event['intHomeScore'] ?? null) ? (int) $event['intHomeScore'] : null,
            'away_score' => $hasScore && is_numeric($event['intAwayScore'] ?? null) ? (int) $event['intAwayScore'] : null,
            'raw' => [
                'source' => 'thesportsdb',
                'sport' => $sport,
                'event_id' => $eventId,
                'status' => $event['strStatus'] ?? null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $payload = [];
        $error = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = Http::timeout($this->timeout)
                    ->acceptJson()
                    ->withHeaders(['User-Agent' => 'Betly Sports Sync/1.0'])
                    ->get(rtrim($this->baseUrl, '/').'/'.trim((string) $this->apiKey).'/'.$endpoint, $query);

                $statusCode = $response->status();

                if ($statusCode === 429 && $attempt === 1) {
                    $retryAfter = max(1, min(60, (int) $response->header('Retry-After', 30)));

                    sleep($retryAfter);

                    continue;
                }

                $success = $response->successful();
                $payload = is_array($response->json()) ? $response->json() : [];

                if (! $success) {
                    $error = mb_substr($response->body(), 0, 1000);
                }

                break;
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
                Log::warning('TheSportsDB multi-sport request failed', [
                    'endpoint' => $endpoint,
                    'error' => $error,
                ]);

                if ($attempt === 1) {
                    usleep(500_000);
                }
            }
        }

        SportsApiLog::create([
            'provider' => 'thesportsdb',
            'endpoint' => $endpoint,
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => $query,
            'response_excerpt' => null,
            'error' => $error,
        ]);

        return $success ? $payload : [];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function kickoff(array $event): ?Carbon
    {
        $timestamp = $event['strTimestamp'] ?? null;

        if (is_string($timestamp) && trim($timestamp) !== '') {
            try {
                return Carbon::parse($timestamp, 'UTC');
            } catch (Throwable) {
                // fall through to date + time
            }
        }

        $date = $event['dateEvent'] ?? null;

        if (! is_string($date) || trim($date) === '') {
            return null;
        }

        $time = is_string($event['strTime'] ?? null) && $event['strTime'] !== '' ? $event['strTime'] : '00:00:00';

        try {
            return Carbon::parse("{$date} {$time}", 'UTC');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function mapStatus(array $event): string
    {
        if (($event['strPostponed'] ?? null) === 'yes') {
            return 'postponed';
        }

        $status = strtoupper(trim((string) ($event['strStatus'] ?? '')));

        return match (true) {
            in_array($status, ['FT', 'AET', 'PEN', 'FINISHED', 'FULL TIME', 'FINAL'], true) => 'finished',
            in_array($status, ['HT', 'HALF TIME', 'HALFTIME'], true) => 'halftime',
            in_array($status, ['LIVE', 'IN PLAY', '1H', '2H', 'INPROGRESS'], true) => 'live',
            in_array($status, ['PST', 'POSTPONED'], true) => 'postponed',
            in_array($status, ['CANC', 'CANCELLED', 'CANCELED'], true) => 'cancelled',
            default => 'scheduled',
        };
    }

    private function season(mixed $value, Carbon $fallback): int
    {
        if (is_string($value) && preg_match('/^(\d{4})/', $value, $matches) === 1) {
            return (int) $matches[1];
        }

        return $fallback->year;
    }
}
