<?php

namespace App\Services\MultiSport;

use App\Models\SportsApiLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * API-Rugby season archive reader (used for historical model training).
 *
 * API-Sports keys are shared across its sport hosts. The free plan exposes
 * completed seasons rather than arbitrary historical dates, which is exactly
 * what the training dataset needs.
 */
class ApiRugbyClient
{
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
     * @param  array{name?: string, country?: ?string}  $meta
     * @return array<int, array<string, mixed>>
     */
    public function seasonGames(int $leagueId, int $season, array $meta = []): array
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
                ->retry(2, 300, throw: false)
                ->get('/games', ['league' => $leagueId, 'season' => $season]);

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
            Log::warning('API-Rugby season request failed', [
                'league' => $leagueId,
                'season' => $season,
                'error' => $error,
            ]);
        }

        SportsApiLog::create([
            'provider' => 'api-rugby',
            'endpoint' => '/games',
            'method' => 'GET',
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'request_payload' => ['league' => $leagueId, 'season' => $season],
            'response_excerpt' => null,
            'error' => $error,
        ]);

        if (! $success) {
            return [];
        }

        $rows = [];

        foreach ((array) ($payload['response'] ?? []) as $game) {
            if (! is_array($game)) {
                continue;
            }

            $row = $this->normalize($game, $leagueId, $season, $meta);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $game
     * @param  array{name?: string, country?: ?string}  $meta
     * @return array<string, mixed>|null
     */
    private function normalize(array $game, int $leagueId, int $season, array $meta): ?array
    {
        $id = (string) ($game['id'] ?? '');
        $date = $game['date'] ?? null;
        $teams = $game['teams'] ?? null;
        $home = is_array($teams) ? ($teams['home'] ?? null) : null;
        $away = is_array($teams) ? ($teams['away'] ?? null) : null;

        if ($id === '' || ! is_string($date) || ! is_array($home) || ! is_array($away)) {
            return null;
        }

        $homeName = trim((string) ($home['name'] ?? ''));
        $awayName = trim((string) ($away['name'] ?? ''));

        if ($homeName === '' || $awayName === '') {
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
        $league = is_array($game['league'] ?? null) ? $game['league'] : [];
        $country = is_array($game['country'] ?? null) ? ($game['country']['name'] ?? null) : null;

        return [
            'provider_id' => "api-rugby:rugby:{$id}",
            'sport' => 'rugby',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => $status,
            'minute' => null,
            'venue' => null,
            'league' => [
                'provider_id' => "api-rugby:{$leagueId}",
                'name' => (string) ($meta['name'] ?? $league['name'] ?? "Rugby League {$leagueId}"),
                'short_name' => (string) ($meta['name'] ?? $league['name'] ?? "Rugby League {$leagueId}"),
                'country' => $meta['country'] ?? $country,
                'logo' => $league['logo'] ?? null,
                'season' => is_numeric($league['season'] ?? null) ? (int) $league['season'] : $season,
                'priority' => 5,
                'round' => filled($game['week'] ?? null) ? 'Round '.$game['week'] : null,
            ],
            'home' => [
                'provider_id' => 'api-rugby:'.(string) ($home['id'] ?? $homeName),
                'name' => $homeName,
                'short_name' => Str::limit($homeName, 30, ''),
                'logo' => $home['logo'] ?? null,
                'country' => $country,
            ],
            'away' => [
                'provider_id' => 'api-rugby:'.(string) ($away['id'] ?? $awayName),
                'name' => $awayName,
                'short_name' => Str::limit($awayName, 30, ''),
                'logo' => $away['logo'] ?? null,
                'country' => $country,
            ],
            'home_score' => $hasScore ? $this->score($scores['home'] ?? null) : null,
            'away_score' => $hasScore ? $this->score($scores['away'] ?? null) : null,
            'raw' => [
                'source' => 'api-rugby',
                'sport' => 'rugby',
                'game_id' => $id,
                'league_id' => $leagueId,
                'season' => $season,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function mapStatus(array $status): string
    {
        $short = strtoupper(trim((string) ($status['short'] ?? '')));
        $long = strtoupper(trim((string) ($status['long'] ?? '')));

        return match (true) {
            in_array($short, ['FT', 'AET', 'PEN', 'AOT'], true) || str_contains($long, 'FINISH') => 'finished',
            in_array($short, ['HT'], true) || str_contains($long, 'HALF') => 'halftime',
            in_array($short, ['LIVE', '1H', '2H', 'ET'], true) || str_contains($long, 'LIVE') => 'live',
            str_contains($long, 'POSTPON') => 'postponed',
            str_contains($long, 'CANCEL') => 'cancelled',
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
