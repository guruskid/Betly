<?php

namespace App\Services\Football;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * SportAPI as the primary live fixture provider.
 *
 * It supplies fixtures, live scores and results across a much wider set of
 * competitions than football-data.org. Lineups and detailed statistics are
 * still collected by SportApiService, and Bet9ja remains the odds source.
 */
class SportApiProvider implements FootballProvider
{
    public function __construct(private readonly SportApiClient $client) {}

    public function name(): string
    {
        return 'sportapi';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function fixturesByDate(string $date, ?int $ttl = null): array
    {
        $fixtures = [];

        foreach ($this->client->fixturesByDate($date, $ttl) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $fixture = $this->normalizeFixture($row);

            if ($fixture !== null) {
                $fixtures[] = $fixture;
            }
        }

        return $fixtures;
    }

    public function liveFixtures(): array
    {
        $date = now()->setTimezone('Europe/Berlin')->toDateString();

        // Live scores change by the minute; the default ten-minute cache would
        // leave the scoreboard stale between polls.
        return array_values(array_filter(
            $this->fixturesByDate($date, 60),
            fn (array $fixture): bool => in_array($fixture['status_short'], ['LIVE', 'HT'], true),
        ));
    }

    public function leagues(): array
    {
        return $this->client->leagues();
    }

    public function standings(int $leagueProviderId, int $season): array
    {
        return $this->client->standings($leagueProviderId);
    }

    public function injuries(int $fixtureProviderId): array
    {
        return [];
    }

    public function fixtureStatistics(int $fixtureProviderId): ?array
    {
        // SportApiService persists lineups and match statistics with the
        // provider's native payload, so the generic detail sync stays out of it.
        return null;
    }

    public function odds(int $fixtureProviderId): ?array
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function normalizeFixture(array $row): ?array
    {
        $id = (int) ($row['id'] ?? 0);
        $home = trim((string) ($row['home_team'] ?? ''));
        $away = trim((string) ($row['away_team'] ?? ''));

        if ($id <= 0 || $home === '' || $away === '') {
            return null;
        }

        $status = (string) ($row['status'] ?? 'Scheduled');
        $minute = $row['minute'] ?? null;
        $statusShort = $this->statusShort($status, $minute);
        $hasPlayedScore = in_array($statusShort, ['LIVE', 'HT', 'FT', 'AET', 'PEN'], true);

        $kickoff = isset($row['kickoff_utc'])
            ? Carbon::parse((string) $row['kickoff_utc'])
            : (isset($row['datetime']) ? Carbon::parse((string) $row['datetime'], 'Europe/Berlin') : null);

        $leagueId = (int) ($row['league_id'] ?? 0);

        return [
            'provider_id' => 'sportapi:'.$id,
            'kickoff_at' => $kickoff?->toIso8601String(),
            'timezone' => 'UTC',
            'status_short' => $statusShort,
            'minute' => is_numeric($minute) ? (int) $minute : null,
            'venue' => null,
            'league' => [
                'provider_id' => $leagueId > 0
                    ? 'sportapi:'.$leagueId
                    : 'sportapi:league-'.(Str::slug((string) ($row['league_name'] ?? 'unknown')) ?: 'unknown'),
                'name' => (string) ($row['league_name'] ?? 'Unknown league'),
                'country' => ($row['league_zone'] ?? null) ?: ($row['league_geo'] ?? null),
                'logo' => null,
                'season' => (int) config('football.season', 2026),
                'round' => null,
            ],
            'home' => [
                'provider_id' => 'sportapi:'.($row['home_id'] ?? Str::slug($home)),
                'name' => $home,
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'sportapi:'.($row['away_id'] ?? Str::slug($away)),
                'name' => $away,
                'logo' => null,
            ],
            'goals' => [
                'home' => $hasPlayedScore && is_numeric($row['home_score'] ?? null) ? (int) $row['home_score'] : null,
                'away' => $hasPlayedScore && is_numeric($row['away_score'] ?? null) ? (int) $row['away_score'] : null,
            ],
            'half_time' => [
                'home' => $hasPlayedScore && is_numeric($row['ht_home'] ?? null) ? (int) $row['ht_home'] : null,
                'away' => $hasPlayedScore && is_numeric($row['ht_away'] ?? null) ? (int) $row['ht_away'] : null,
            ],
            'raw' => [
                'source' => 'sportapi',
                'sportapi_fixture_id' => $id,
                'sportapi_league_id' => $leagueId > 0 ? $leagueId : null,
                'status' => $status,
                'minute' => $minute,
            ],
        ];
    }

    private function statusShort(string $status, mixed $minute): string
    {
        if (strtoupper($status) === 'LIVE' && $minute === 'HT') {
            return 'HT';
        }

        return match (strtoupper($status)) {
            'LIVE' => 'LIVE',
            'HT' => 'HT',
            'FT' => 'FT',
            'AET' => 'AET',
            'PENS' => 'PEN',
            'POSTPONED' => 'PST',
            'CANCELLED' => 'CANC',
            // A suspended match is not being played. Treat it like a postponed
            // fixture so it does not appear as live on the desk.
            'SUSPENDED' => 'PST',
            default => 'NS',
        };
    }
}
