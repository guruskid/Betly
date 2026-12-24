<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * API-Basketball reader for global men's competitions.
 *
 * The free API-Sports plan exposes a rolling three-day window by date and
 * completed seasons by league. Europe's cups and domestic leagues are filled
 * here while NBA stays on the ESPN path to avoid duplicate fixtures.
 */
class ApiBasketballClient
{
    private const EXCLUDED_LEAGUE_PATTERN = '/women|wnba|femenina|feminin|moteru|\bw\b|u1[6-9]|u2[0-3]|ncaa|\bnba\b|g league|summer league/i';

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $baseUrl,
        private readonly int $timeout = 40,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function gamesForDate(CarbonInterface $date): array
    {
        $payload = $this->request(['date' => $date->toDateString()]);

        return $this->normalizeResponse($payload);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function seasonGames(int $leagueId, string|int $season): array
    {
        $payload = $this->request(['league' => $leagueId, 'season' => $season]);

        return $this->normalizeResponse($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function normalizeResponse(array $payload): array
    {
        $rows = [];

        foreach ((array) ($payload['response'] ?? []) as $game) {
            if (! is_array($game)) {
                continue;
            }

            $row = $this->normalize($game);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(array $query): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $started = microtime(true);
        $statusCode = null;
        $success = false;
        $payload = [];
        $error = null;

        try {
            $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->withHeaders(['x-apisports-key' => (string) $this->apiKey])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout($this->timeout)
                ->retry(1, 300, throw: false)
                ->get('/games', $query);

            $statusCode = $response->status();
            $success = $response->successful();
            $payload = is_array($response->json()) ? $response->json() : [];

            if (! $success) {
                $error = mb_substr($response->body(), 0, 1000);
            } elseif (($payload['errors'] ?? []) !== []) {
                $success = false;
                $error = json_encode($payload['errors']);
            }
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            Log::warning('API-Basketball request failed', ['query' => $query, 'error' => $error]);
        }

        SportsApiLog::create([
            'provider' => 'api-basketball',
            'endpoint' => '/games',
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
     * @param  array<string, mixed>  $game
     * @return array<string, mixed>|null
     */
    private function normalize(array $game): ?array
    {
        $id = (string) ($game['id'] ?? '');
        $date = $game['date'] ?? null;
        $teams = $game['teams'] ?? null;
        $home = is_array($teams) ? ($teams['home'] ?? null) : null;
        $away = is_array($teams) ? ($teams['away'] ?? null) : null;
        $league = is_array($game['league'] ?? null) ? $game['league'] : [];

        if ($id === '' || ! is_string($date) || ! is_array($home) || ! is_array($away)) {
            return null;
        }

        $homeName = trim((string) ($home['name'] ?? ''));
        $awayName = trim((string) ($away['name'] ?? ''));
        $leagueName = trim((string) ($league['name'] ?? ''));

        if ($homeName === '' || $awayName === '' || $this->isExcludedLeague($leagueName, (int) ($league['id'] ?? 0))) {
            return null;
        }

        try {
            $kickoff = Carbon::parse($date)->utc();
        } catch (Throwable) {
            return null;
        }

        $status = $this->mapStatus($game['status'] ?? []);
        $hasScore = in_array($status, ['finished', 'live', 'halftime'], true);
        $scores = is_array($game['scores'] ?? null) ? $game['scores'] : [];
        $homeScoreRow = is_array($scores['home'] ?? null) ? $scores['home'] : [];
        $awayScoreRow = is_array($scores['away'] ?? null) ? $scores['away'] : [];
        $htHome = $this->halfTimeScore($homeScoreRow);
        $htAway = $this->halfTimeScore($awayScoreRow);
        $country = is_array($game['country'] ?? null) ? ($game['country']['name'] ?? null) : null;
        $leagueId = (int) ($league['id'] ?? 0);

        $season = $league['season'] ?? $kickoff->year;
        if (is_string($season) && preg_match('/^(\d{4})/', $season, $matches) === 1) {
            $season = (int) $matches[1];
        }

        return [
            'provider_id' => "api-basketball:basketball:{$id}",
            'sport' => 'basketball',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => $status,
            'minute' => null,
            'venue' => filled($game['venue'] ?? null) ? (string) $game['venue'] : null,
            'league' => [
                'provider_id' => "api-basketball:{$leagueId}",
                'name' => $leagueName !== '' ? $leagueName : 'Unknown league',
                'short_name' => $leagueName !== '' ? $leagueName : 'Basketball',
                'country' => $country,
                'logo' => $league['logo'] ?? null,
                'season' => is_numeric($season) ? (int) $season : $kickoff->year,
                'priority' => $this->priorityForLeague($leagueId),
                'round' => filled($game['week'] ?? null) ? 'Round '.$game['week'] : null,
            ],
            'home' => [
                'provider_id' => 'api-basketball:'.(string) ($home['id'] ?? $homeName),
                'name' => $homeName,
                'short_name' => Str::limit($homeName, 30, ''),
                'logo' => $home['logo'] ?? null,
                'country' => $country,
            ],
            'away' => [
                'provider_id' => 'api-basketball:'.(string) ($away['id'] ?? $awayName),
                'name' => $awayName,
                'short_name' => Str::limit($awayName, 30, ''),
                'logo' => $away['logo'] ?? null,
                'country' => $country,
            ],
            'home_score' => $hasScore ? $this->score($scores['home'] ?? null) : null,
            'away_score' => $hasScore ? $this->score($scores['away'] ?? null) : null,
            'ht_home_score' => $hasScore ? $htHome : null,
            'ht_away_score' => $hasScore ? $htAway : null,
            'raw' => [
                'source' => 'api-basketball',
                'sport' => 'basketball',
                'game_id' => $id,
                'league_id' => $leagueId,
                'status' => $game['status']['short'] ?? null,
            ],
        ];
    }

    /**
     * Sum first- and second-quarter points when the provider published them.
     *
     * @param  array<string, mixed>  $scoreRow
     */
    private function halfTimeScore(array $scoreRow): ?int
    {
        $first = $scoreRow['quarter_1'] ?? null;
        $second = $scoreRow['quarter_2'] ?? null;

        if (is_numeric($first) && is_numeric($second)) {
            return (int) $first + (int) $second;
        }

        return null;
    }

    private function isExcludedLeague(string $name, int $leagueId): bool
    {
        if (in_array($leagueId, [12, 20, 107, 116, 125, 219, 260, 263, 265, 359, 360, 423], true)) {
            return true;
        }

        return $name !== '' && preg_match(self::EXCLUDED_LEAGUE_PATTERN, $name) === 1;
    }

    private function priorityForLeague(int $leagueId): int
    {
        return match ($leagueId) {
            120 => 2, // Euroleague
            194 => 3, // Eurocup
            202, 201 => 4, // Champions League, FIBA Europe Cup
            72, 1 => 5, // Polish PLK, Australian NBL
            default => 6,
        };
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function mapStatus(array $status): string
    {
        $short = strtoupper(trim((string) ($status['short'] ?? '')));
        $long = strtoupper(trim((string) ($status['long'] ?? '')));

        return match (true) {
            in_array($short, ['FT', 'AOT', 'OT', 'FINAL'], true) || str_contains($long, 'FINISH') => 'finished',
            in_array($short, ['HT', 'HALFTIME'], true) || str_contains($long, 'HALF') => 'halftime',
            in_array($short, ['Q1', 'Q2', 'Q3', 'Q4', 'BT', 'OT', 'LIVE'], true) => 'live',
            in_array($short, ['POST', 'PST'], true) || str_contains($long, 'POSTPON') => 'postponed',
            str_contains($long, 'CANCEL') || in_array($short, ['CANC', 'CANCELED'], true) => 'cancelled',
            default => 'scheduled',
        };
    }

    private function score(mixed $value): ?int
    {
        if (is_array($value)) {
            $value = $value['total'] ?? null;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
