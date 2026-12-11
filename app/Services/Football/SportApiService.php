<?php

namespace App\Services\Football;

use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Models\MatchStatistic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Enriches existing provider fixtures with SportAPI lineups and statistics.
 *
 * SportAPI is never used to create fixtures: it only adds information to a
 * fixture that already exists from the live provider, so a name mismatch can
 * never duplicate the schedule.
 */
class SportApiService
{
    public function __construct(private readonly SportApiClient $client) {}

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * @return array{checked: int, mapped: int, lineups: int, unavailable: int, missing: int}
     */
    public function syncLineups(int $daysAhead = 1, int $limit = 30, int $windowMinutes = 120): array
    {
        $stats = ['checked' => 0, 'mapped' => 0, 'lineups' => 0, 'unavailable' => 0, 'missing' => 0];

        $fixtures = Fixture::query()
            ->upcoming()
            ->real()
            ->whereBetween('kickoff_at', [now()->subMinutes(10), now()->addDays(max(1, $daysAhead))])
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderBy('kickoff_at')
            ->limit(max(1, $limit))
            ->get()
            ->filter(fn (Fixture $fixture): bool => $fixture->kickoff_at->lte(now()->addMinutes($windowMinutes)));

        foreach ($fixtures as $fixture) {
            $stats['checked']++;

            if ($this->alreadySynced($fixture, 'lineups_synced_at') && $fixture->lineups()->exists()) {
                continue;
            }

            if ($this->attemptedRecently($fixture, 'lineups_attempted_at', 20)) {
                continue;
            }

            $sportFixtureId = $this->sportFixtureId($fixture);

            if ($sportFixtureId === null) {
                $stats['missing']++;
                $this->markAttempt($fixture, 'lineups_attempted_at');

                continue;
            }

            $stats['mapped']++;

            try {
                $lineups = $this->client->lineups($sportFixtureId);
            } catch (Throwable $exception) {
                report($exception);
                $stats['unavailable']++;
                $this->markAttempt($fixture, 'lineups_attempted_at');

                continue;
            }

            if ($lineups === null) {
                $stats['unavailable']++;
                $this->markAttempt($fixture, 'lineups_attempted_at');

                continue;
            }

            $this->persistLineups($fixture, $lineups);
            $this->markSynced($fixture, 'lineups_synced_at');
            $stats['lineups']++;
        }

        return $stats;
    }

    /**
     * Backfill lineups for recently finished matches so the model can learn
     * from confirmed XIs. A starting XI is published before kick-off, so using
     * it as a training feature does not leak the result.
     *
     * @return array{checked: int, mapped: int, lineups: int, unavailable: int, missing: int}
     */
    public function syncHistoricalLineups(int $daysBack = 14, int $limit = 40): array
    {
        $stats = ['checked' => 0, 'mapped' => 0, 'lineups' => 0, 'unavailable' => 0, 'missing' => 0];

        $fixtures = Fixture::query()
            ->finished()
            ->real()
            ->where('kickoff_at', '>=', now()->subDays(max(1, $daysBack)))
            ->whereDoesntHave('lineups', fn ($query) => $query->where('is_starter', true))
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderByDesc('kickoff_at')
            ->limit(max(1, $limit))
            ->get();

        foreach ($fixtures as $fixture) {
            $stats['checked']++;

            if ($this->alreadySynced($fixture, 'lineups_synced_at') && $fixture->lineups()->exists()) {
                continue;
            }

            if ($this->attemptedRecently($fixture, 'lineups_attempted_at', 60)) {
                continue;
            }

            $sportFixtureId = $this->sportFixtureId($fixture);

            if ($sportFixtureId === null) {
                $stats['missing']++;
                $this->markAttempt($fixture, 'lineups_attempted_at');

                continue;
            }

            $stats['mapped']++;

            try {
                $lineups = $this->client->lineups($sportFixtureId);
            } catch (Throwable $exception) {
                report($exception);
                $stats['unavailable']++;
                $this->markAttempt($fixture, 'lineups_attempted_at');

                continue;
            }

            if ($lineups === null) {
                $stats['unavailable']++;
                $this->markAttempt($fixture, 'lineups_attempted_at');

                continue;
            }

            $this->persistLineups($fixture, $lineups);
            $this->markSynced($fixture, 'lineups_synced_at');
            $stats['lineups']++;
        }

        return $stats;
    }

    /**
     * @return array{checked: int, mapped: int, updated: int, unavailable: int, missing: int}
     */
    public function syncStatistics(int $finishedDays = 2, int $limit = 60): array
    {
        $stats = ['checked' => 0, 'mapped' => 0, 'updated' => 0, 'unavailable' => 0, 'missing' => 0];

        $fixtures = Fixture::query()
            ->finished()
            ->real()
            ->where('kickoff_at', '>=', now()->subDays(max(1, $finishedDays)))
            ->whereNotNull('home_score')
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderByDesc('kickoff_at')
            ->limit(max(1, $limit))
            ->get();

        foreach ($fixtures as $fixture) {
            $stats['checked']++;

            if ($this->alreadySynced($fixture, 'stats_synced_at')) {
                continue;
            }

            if ($this->attemptedRecently($fixture, 'stats_attempted_at', 30)) {
                continue;
            }

            $sportFixtureId = $this->sportFixtureId($fixture);

            if ($sportFixtureId === null) {
                $stats['missing']++;
                $this->markAttempt($fixture, 'stats_attempted_at');

                continue;
            }

            $stats['mapped']++;

            try {
                $statistics = $this->client->statistics($sportFixtureId);
            } catch (Throwable $exception) {
                report($exception);
                $stats['unavailable']++;
                $this->markAttempt($fixture, 'stats_attempted_at');

                continue;
            }

            if ($statistics === null) {
                $stats['unavailable']++;
                $this->markAttempt($fixture, 'stats_attempted_at');

                continue;
            }

            $this->persistStatistics($fixture, $statistics);
            $this->markSynced($fixture, 'stats_synced_at');
            $stats['updated']++;
        }

        return $stats;
    }

    public function enrichHalfTime(Fixture $fixture): bool
    {
        $id = $this->sportFixtureId($fixture);

        if ($id === null) {
            return false;
        }

        $detail = $this->client->fixture($id);

        if ($detail === null) {
            return false;
        }

        $updates = [];

        foreach ([
            'ht_home' => 'ht_home_score',
            'ht_away' => 'ht_away_score',
            'home_score' => 'home_score',
            'away_score' => 'away_score',
        ] as $source => $target) {
            if (array_key_exists($source, $detail) && is_numeric($detail[$source])) {
                $updates[$target] = (int) $detail[$source];
            }
        }

        if ($updates === []) {
            return false;
        }

        $fixture->forceFill($updates)->save();

        return true;
    }

    public function enrichStatistics(Fixture $fixture): bool
    {
        $id = $this->sportFixtureId($fixture);

        if ($id === null) {
            return false;
        }

        $statistics = $this->client->statistics($id);

        if ($statistics === null) {
            return false;
        }

        $this->persistStatistics($fixture, $statistics);

        return true;
    }

    private function sportFixtureId(Fixture $fixture): ?int
    {
        $existing = (int) ($fixture->external_payload['sportapi_fixture_id'] ?? 0);

        if ($existing > 0) {
            return $existing;
        }

        $fixture->loadMissing(['homeTeam', 'awayTeam']);

        if (! $fixture->homeTeam || ! $fixture->awayTeam) {
            return null;
        }

        $row = $this->client->findFixture(
            $fixture->homeTeam->name,
            $fixture->awayTeam->name,
            Carbon::parse($fixture->kickoff_at),
        );

        if ($row === null) {
            return null;
        }

        $id = (int) ($row['id'] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $payload = $fixture->external_payload ?? [];
        $payload['sportapi_fixture_id'] = $id;
        $payload['sportapi_league_id'] = $row['league_id'] ?? null;
        $fixture->forceFill(['external_payload' => $payload])->save();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $lineups
     */
    private function persistLineups(Fixture $fixture, array $lineups): void
    {
        $sides = [
            'home' => $fixture->home_team_id,
            'away' => $fixture->away_team_id,
        ];

        DB::transaction(function () use ($fixture, $lineups, $sides): void {
            foreach ($sides as $side => $teamId) {
                $data = $lineups[$side] ?? null;

                if (! is_array($data)) {
                    continue;
                }

                FixtureLineup::query()
                    ->where('fixture_id', $fixture->id)
                    ->where('team_id', $teamId)
                    ->delete();

                $rows = [];

                foreach (['starters' => true, 'subs' => false] as $bucket => $isStarter) {
                    foreach ((array) ($data[$bucket] ?? []) as $player) {
                        if (! is_array($player)) {
                            continue;
                        }

                        $name = trim((string) ($player['name'] ?? ''));

                        if ($name === '') {
                            continue;
                        }

                        $key = FixtureLineup::keyFor($name);

                        if ($key === '') {
                            continue;
                        }

                        $rows[$key] = [
                            'fixture_id' => $fixture->id,
                            'team_id' => $teamId,
                            'player_name' => $name,
                            'player_key' => $key,
                            'position' => ($player['position'] ?? null) ?: null,
                            'shirt_number' => is_numeric($player['shirt'] ?? null) ? (int) $player['shirt'] : null,
                            'is_starter' => $isStarter,
                            'is_captain' => (bool) ($player['is_captain'] ?? false),
                            'mins_played' => is_numeric($player['mins_played'] ?? null) ? (int) $player['mins_played'] : null,
                            'source' => 'sportapi',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }

                if ($rows !== []) {
                    FixtureLineup::query()->insert(array_values($rows));
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $statistics
     */
    private function persistStatistics(Fixture $fixture, array $statistics): void
    {
        $sides = [
            'home' => [$fixture->home_team_id, true],
            'away' => [$fixture->away_team_id, false],
        ];

        DB::transaction(function () use ($fixture, $statistics, $sides): void {
            foreach ($sides as $side => [$teamId, $isHome]) {
                $data = $statistics[$side] ?? null;

                if (! is_array($data)) {
                    continue;
                }

                $row = MatchStatistic::query()->firstOrNew([
                    'fixture_id' => $fixture->id,
                    'team_id' => $teamId,
                ]);

                $row->fill([
                    'is_home' => $isHome,
                    'shots' => $this->intOrNull($data['shots'] ?? null) ?? $row->shots,
                    'shots_on_target' => $this->intOrNull($data['shots_on_target'] ?? null) ?? $row->shots_on_target,
                    'shots_off_target' => $this->intOrNull($data['shots_off_target'] ?? null) ?? $row->shots_off_target,
                    'fouls' => $this->intOrNull($data['fouls'] ?? null) ?? $row->fouls,
                    'passes' => $this->intOrNull($data['total_passes'] ?? null) ?? $row->passes,
                    'pass_accuracy' => $this->floatOrNull($data['pass_accuracy'] ?? null) ?? $row->pass_accuracy,
                    'yellow_cards' => $this->intOrNull($data['yellow_cards'] ?? null) ?? $row->yellow_cards,
                    'saves' => $this->intOrNull($data['saves'] ?? null) ?? $row->saves,
                    'tackles' => $this->intOrNull($data['tackles'] ?? null) ?? $row->tackles,
                    'tackle_success' => $this->floatOrNull($data['tackle_success'] ?? null) ?? $row->tackle_success,
                ])->save();
            }
        });
    }

    private function alreadySynced(Fixture $fixture, string $key): bool
    {
        return filled($fixture->external_payload[$key] ?? null);
    }

    private function attemptedRecently(Fixture $fixture, string $key, int $minutes = 10): bool
    {
        $timestamp = $fixture->external_payload[$key] ?? null;

        if (! is_string($timestamp) || $timestamp === '') {
            return false;
        }

        try {
            return Carbon::parse($timestamp)->greaterThan(now()->subMinutes($minutes));
        } catch (Throwable) {
            return false;
        }
    }

    private function markAttempt(Fixture $fixture, string $key): void
    {
        $payload = $fixture->external_payload ?? [];
        $payload[$key] = now()->toIso8601String();
        $fixture->forceFill(['external_payload' => $payload])->save();
    }

    private function markSynced(Fixture $fixture, string $key): void
    {
        $payload = $fixture->external_payload ?? [];
        $payload[$key] = now()->toIso8601String();
        unset($payload[str_replace('_synced_at', '_attempted_at', $key)]);
        $fixture->forceFill(['external_payload' => $payload])->save();
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }
}
