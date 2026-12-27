<?php

namespace App\Services\Football;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * API-Football runs alongside the primary SportAPI feed instead of replacing
 * it. It fills competitions the primary feed does not publish and supplies
 * historical results for model training. Matches already imported by the
 * primary provider are updated rather than duplicated.
 */
class ApiFootballSupplementImporter
{
    public function __construct(
        private readonly ApiFootballProvider $provider,
        private readonly TeamNameResolver $teams,
        private readonly FootballDataService $football,
    ) {}

    public function isConfigured(): bool
    {
        return $this->provider->isConfigured();
    }

    /**
     * @return array<int, int>
     */
    public function configuredLeagueIds(): array
    {
        return array_map('intval', array_keys((array) config('football.api_football_leagues', [])));
    }

    /**
     * @return array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}
     */
    public function importDateRange(Carbon $from, Carbon $to, ?array $leagueIds = null, ?int $cacheTtl = null): array
    {
        $leagueIds = $leagueIds ?? $this->configuredLeagueIds();
        $totals = $this->emptyResult();
        $totals['leagues'] = count($leagueIds);

        for ($date = $from->copy()->startOfDay(); $date->lte($to); $date->addDay()) {
            try {
                $rows = $this->provider->fixturesForDate($date->toDateString(), $cacheTtl);
            } catch (Throwable $exception) {
                Log::warning('API-Football date import failed', [
                    'date' => $date->toDateString(),
                    'error' => $exception->getMessage(),
                ]);

                continue;
            }

            $totals = $this->addResult($totals, $this->importRows(
                $this->filterLeagues($rows, $leagueIds),
            ));
        }

        return $totals;
    }

    /**
     * @return array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}
     */
    public function importLive(?array $leagueIds = null): array
    {
        $leagueIds = $leagueIds ?? $this->configuredLeagueIds();

        try {
            $rows = $this->provider->liveFixturesFresh(90);
        } catch (Throwable $exception) {
            Log::warning('API-Football live import failed', ['error' => $exception->getMessage()]);

            return $this->emptyResult();
        }

        return $this->addResult($this->emptyResult(), $this->importRows(
            $this->filterLeagues($rows, $leagueIds),
        ));
    }

    /**
     * Import a complete league season, used to backfill results for training.
     *
     * @return array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}
     */
    public function importLeagueSeason(
        int $leagueProviderId,
        int $season,
        ?Carbon $from = null,
        ?Carbon $to = null,
        ?int $cacheTtl = null,
    ): array {
        try {
            $rows = $this->provider->fixturesByLeague(
                $leagueProviderId,
                $season,
                $from?->toDateString(),
                $to?->toDateString(),
                $cacheTtl,
            );
        } catch (Throwable $exception) {
            Log::warning('API-Football league import failed', [
                'league' => $leagueProviderId,
                'season' => $season,
                'error' => $exception->getMessage(),
            ]);

            return $this->emptyResult();
        }

        $rows = array_values(array_filter(
            $rows,
            fn (array $row): bool => (int) ($row['league']['provider_id'] ?? 0) === $leagueProviderId,
        ));

        return $this->addResult(
            ['leagues' => 1] + $this->emptyResult(),
            $this->importRows($rows),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}
     */
    public function importRows(array $rows): array
    {
        $result = $this->emptyResult();

        foreach ($rows as $row) {
            try {
                $outcome = $this->persistRow($row);
            } catch (Throwable $exception) {
                $result['skipped']++;

                Log::warning('Unable to persist API-Football fixture', [
                    'provider_id' => $row['provider_id'] ?? null,
                    'error' => $exception->getMessage(),
                ]);

                continue;
            }

            if ($outcome === null) {
                $result['skipped']++;

                continue;
            }

            $outcome === 'created' ? $result['created']++ : $result['updated']++;

            if (($row['status_short'] ?? null) === 'FT') {
                $result['finished']++;
            } else {
                $result['scheduled']++;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function persistRow(array $row): ?string
    {
        $providerId = (string) ($row['provider_id'] ?? '');

        if ($providerId === '' || ! is_array($row['league'] ?? null)) {
            return null;
        }

        $league = $this->resolveLeague($row['league']);
        $leagueCountry = $this->teams->normalizeCountry($row['league']['country'] ?? null);
        $home = $this->resolveTeam($row['home'] ?? [], $leagueCountry);
        $away = $this->resolveTeam($row['away'] ?? [], $leagueCountry);

        if (! $home || ! $away || $home->is($away)) {
            return null;
        }

        $kickoff = Carbon::parse((string) $row['kickoff_at'])->setTimezone(config('app.timezone'));
        $status = $this->football->mapStatus((string) ($row['status_short'] ?? 'NS'));
        $goalsHome = $this->integer($row['goals']['home'] ?? null);
        $goalsAway = $this->integer($row['goals']['away'] ?? null);
        $htHome = $this->integer($row['half_time']['home'] ?? null);
        $htAway = $this->integer($row['half_time']['away'] ?? null);
        $hasScore = $goalsHome !== null && $goalsAway !== null;
        $hasHalfTimeScore = $htHome !== null && $htAway !== null;
        $finished = $status === FixtureStatus::Finished && $hasScore;
        $apiId = 'api-football:'.$providerId;

        $fixture = Fixture::query()->where('provider_id', $apiId)->first();
        $counterpart = $this->findCounterpart($home->id, $away->id, $kickoff, $fixture?->id);

        if ($fixture && $counterpart) {
            // The supplement row and a primary-feed row describe the same
            // match. Keep the primary record (it owns live updates) and fold
            // the supplement copy into it.
            $fixture = $this->mergeSupplement($fixture, $counterpart, $league);
        } else {
            $fixture ??= $counterpart;
        }

        $payload = array_merge(
            is_array($fixture?->external_payload) ? $fixture->external_payload : [],
            $this->payload($row),
        );

        if (! $fixture) {
            $fixture = Fixture::create([
                'provider_id' => $apiId,
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => $kickoff,
                'status' => $status,
                'minute' => $this->integer($row['minute'] ?? null),
                'home_score' => $hasScore ? $goalsHome : null,
                'away_score' => $hasScore ? $goalsAway : null,
                'ht_home_score' => $hasHalfTimeScore ? $htHome : null,
                'ht_away_score' => $hasHalfTimeScore ? $htAway : null,
                'venue' => ($row['venue'] ?? null) ?: null,
                'round' => $row['league']['round'] ?? null,
                'season' => $this->integer($row['league']['season'] ?? null) ?? (int) config('football.api_football_season', 2026),
                'is_featured' => $league->priority <= 4,
                'is_demo' => false,
                'last_synced_at' => now(),
                'external_payload' => $payload,
            ]);

            $this->recordForm($fixture);

            return 'created';
        }

        $fixture->fill($this->updatesFor($fixture, $row, $status, [
            'kickoff_at' => $kickoff,
            'goals_home' => $goalsHome,
            'goals_away' => $goalsAway,
            'ht_home' => $htHome,
            'ht_away' => $htAway,
            'finished' => $finished,
            'owned' => $fixture->provider_id === $apiId,
        ]) + [
            'league_id' => $league->id,
            'external_payload' => $payload,
            'last_synced_at' => now(),
        ])->save();

        $this->recordForm($fixture);

        return 'updated';
    }

    /**
     * Same meeting by teams and kickoff, regardless of the league the primary
     * feed attached it to. Primary feeds match leagues by name, so competitions
     * such as "Bundesliga" (Germany vs Austria) or "League Two" (England vs
     * Scotland) can land in the wrong league; the curated supplement feed
     * fixes the competition instead of creating a second fixture.
     */
    private function findCounterpart(int $homeTeamId, int $awayTeamId, Carbon $kickoff, ?int $excludeId = null): ?Fixture
    {
        return Fixture::query()
            ->where('home_team_id', $homeTeamId)
            ->where('away_team_id', $awayTeamId)
            ->whereBetween('kickoff_at', [$kickoff->copy()->subHours(36), $kickoff->copy()->addHours(36)])
            ->when($excludeId !== null, fn ($query) => $query->whereKeyNot($excludeId))
            ->orderByRaw("provider_id like 'api-football:%'")
            ->first();
    }

    private function mergeSupplement(Fixture $supplement, Fixture $primary, League $league): Fixture
    {
        $primary->fill([
            'league_id' => $league->id,
            'season' => $primary->season ?? $supplement->season,
            'external_payload' => array_merge(
                is_array($primary->external_payload) ? $primary->external_payload : [],
                is_array($supplement->external_payload) ? $supplement->external_payload : [],
            ),
        ])->save();

        $supplement->delete();

        return $primary->refresh();
    }

    /**
     * Primary-feed fixtures stay owned by the primary provider; the supplement
     * only fills gaps and adopts a final result when the primary feed is behind.
     *
     * @param  array{kickoff_at: Carbon, goals_home: ?int, goals_away: ?int, ht_home: ?int, ht_away: ?int, finished: bool, owned: bool}  $data
     * @return array<string, mixed>
     */
    private function updatesFor(Fixture $fixture, array $row, FixtureStatus $status, array $data): array
    {
        $updates = [];

        if ($data['owned']) {
            $updates = [
                'status' => $status,
                'kickoff_at' => $data['kickoff_at'],
                'minute' => $this->integer($row['minute'] ?? null),
                'venue' => ($row['venue'] ?? null) ?: $fixture->venue,
                'round' => $row['league']['round'] ?? $fixture->round,
            ];

            if ($data['goals_home'] !== null && $data['goals_away'] !== null) {
                $updates['home_score'] = $data['goals_home'];
                $updates['away_score'] = $data['goals_away'];
            }

            if ($data['ht_home'] !== null && $data['ht_away'] !== null) {
                $updates['ht_home_score'] = $data['ht_home'];
                $updates['ht_away_score'] = $data['ht_away'];
            }

            return $updates;
        }

        if ($data['finished'] && $fixture->status !== FixtureStatus::Finished) {
            $updates['status'] = FixtureStatus::Finished;
            $updates['home_score'] = $data['goals_home'];
            $updates['away_score'] = $data['goals_away'];
            $updates['ht_home_score'] = $data['ht_home'] ?? $fixture->ht_home_score;
            $updates['ht_away_score'] = $data['ht_away'] ?? $fixture->ht_away_score;
        }

        if (blank($fixture->venue) && filled($row['venue'] ?? null)) {
            $updates['venue'] = $row['venue'];
        }

        return $updates;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveLeague(array $data): League
    {
        $apiId = (int) ($data['provider_id'] ?? 0);
        $mapped = config('football.api_football_leagues.'.$apiId);
        $country = $this->teams->normalizeCountry($mapped['country'] ?? ($data['country'] ?? null));
        $name = (string) ($mapped['name'] ?? ($data['name'] ?? 'Unknown league'));

        $league = League::query()->where('name', $name)->first();

        if (! $league && ! $mapped) {
            $league = League::query()
                ->where('name', (string) ($data['name'] ?? $name))
                ->when($country !== null, fn ($query) => $query->where('country', $country))
                ->first();
        }

        if (! $league) {
            $league = new League(['provider_id' => 'api-football:'.$apiId]);
        }

        $payload = array_merge(
            is_array($league->external_payload) ? $league->external_payload : [],
            array_filter([
                'api_football_league_id' => $apiId > 0 ? $apiId : null,
                'api_football_season' => $this->integer($data['season'] ?? null),
                'api_football_country' => $data['country'] ?? null,
            ], fn (mixed $value): bool => $value !== null),
        );

        $league->fill([
            'name' => $league->exists ? $league->name : $name,
            'country' => $league->country ?: $country,
            'logo_url' => ($data['logo'] ?? null) ?: $league->logo_url,
            'season' => $this->integer($data['season'] ?? null) ?? $league->season ?? (int) config('football.api_football_season', 2026),
            'is_active' => true,
            'priority' => $league->priority ?? 10,
            'external_payload' => $payload,
        ])->save();

        return $league;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveTeam(array $data, ?string $country = null): ?Team
    {
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $country = $this->teams->normalizeCountry($data['country'] ?? $country);

        return $this->teams->resolveInCountry($name, $country, $data['logo'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function payload(array $row): array
    {
        return array_filter([
            'source' => 'api-football',
            'api_football_fixture_id' => $this->integer($row['provider_id'] ?? null),
            'api_football_league_id' => $this->integer($row['league']['provider_id'] ?? null),
            'api_football_season' => $this->integer($row['league']['season'] ?? null),
            'api_football_home_id' => $this->integer($row['home']['provider_id'] ?? null),
            'api_football_away_id' => $this->integer($row['away']['provider_id'] ?? null),
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, int>  $leagueIds
     * @return array<int, array<string, mixed>>
     */
    private function filterLeagues(array $rows, array $leagueIds): array
    {
        if ($leagueIds === []) {
            return [];
        }

        return array_values(array_filter(
            $rows,
            fn (array $row): bool => in_array((int) ($row['league']['provider_id'] ?? 0), $leagueIds, true),
        ));
    }

    private function recordForm(Fixture $fixture): void
    {
        if ($fixture->status !== FixtureStatus::Finished || $fixture->home_score === null || $fixture->away_score === null) {
            return;
        }

        $this->football->recordTeamForm($fixture->refresh());
    }

    private function integer(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}
     */
    private function emptyResult(): array
    {
        return ['leagues' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'finished' => 0, 'scheduled' => 0];
    }

    /**
     * @param  array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}  $total
     * @param  array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}  $result
     * @return array{leagues: int, created: int, updated: int, skipped: int, finished: int, scheduled: int}
     */
    private function addResult(array $total, array $result): array
    {
        return [
            'leagues' => max($total['leagues'], $result['leagues']),
            'created' => $total['created'] + $result['created'],
            'updated' => $total['updated'] + $result['updated'],
            'skipped' => $total['skipped'] + $result['skipped'],
            'finished' => $total['finished'] + $result['finished'],
            'scheduled' => $total['scheduled'] + $result['scheduled'],
        ];
    }
}
