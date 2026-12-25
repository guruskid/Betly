<?php

namespace App\Services\MultiSport;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use App\Services\Football\TeamNameKey;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Persists non-football provider rows into the shared fixture tables.
 *
 * Unlike the football resolver this one scopes every team and league to its
 * sport, so clubs/athletes with the same name across sports never merge.
 */
class MultiSportFixtureImporter
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int, updated: int, skipped: int}
     */
    public function importRows(array $rows): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            try {
                $outcome = $this->persist($row);
                $result[$outcome]++;
            } catch (Throwable $exception) {
                $result['skipped']++;
                Log::warning('Unable to persist multi-sport fixture', [
                    'provider_id' => $row['provider_id'] ?? null,
                    'sport' => $row['sport'] ?? null,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function persist(array $row): string
    {
        $providerId = (string) ($row['provider_id'] ?? '');
        $sport = (string) ($row['sport'] ?? '');

        if ($providerId === '' || $sport === '' || ! is_array($row['league'] ?? null) || ! is_array($row['home'] ?? null) || ! is_array($row['away'] ?? null)) {
            throw new \InvalidArgumentException('Multi-sport fixture row is incomplete.');
        }

        return DB::transaction(function () use ($row, $providerId, $sport): string {
            $league = $this->resolveLeague($sport, $row['league']);
            $home = $this->resolveTeam($sport, $row['home'], $row['league']['country'] ?? null);
            $away = $this->resolveTeam($sport, $row['away'], $row['league']['country'] ?? null);

            if ($home->is($away)) {
                throw new \InvalidArgumentException('A fixture cannot use the same team on both sides.');
            }

            $kickoff = Carbon::parse((string) $row['kickoff_at'])->setTimezone(config('app.timezone'));
            $status = FixtureStatus::tryFrom((string) ($row['status'] ?? '')) ?? FixtureStatus::Scheduled;
            $hasScore = in_array($status, [FixtureStatus::Finished, FixtureStatus::Live, FixtureStatus::Halftime], true);
            $homeScore = $hasScore && is_numeric($row['home_score'] ?? null) ? (int) $row['home_score'] : null;
            $awayScore = $hasScore && is_numeric($row['away_score'] ?? null) ? (int) $row['away_score'] : null;
            $htHomeScore = $hasScore && is_numeric($row['ht_home_score'] ?? null) ? (int) $row['ht_home_score'] : null;
            $htAwayScore = $hasScore && is_numeric($row['ht_away_score'] ?? null) ? (int) $row['ht_away_score'] : null;
            $season = is_numeric($row['league']['season'] ?? null)
                ? (int) $row['league']['season']
                : $kickoff->year;

            $fixture = Fixture::query()->where('provider_id', $providerId)->first();

            if (! $fixture) {
                $counterpart = Fixture::query()
                    ->where('sport', $sport)
                    ->where('home_team_id', $home->id)
                    ->where('away_team_id', $away->id)
                    ->whereBetween('kickoff_at', [
                        $kickoff->copy()->subHours(12),
                        $kickoff->copy()->addHours(12),
                    ])
                    ->first();

                if ($counterpart) {
                    if ($status === FixtureStatus::Finished
                        && $counterpart->status !== FixtureStatus::Finished
                        && $homeScore !== null
                        && $awayScore !== null) {
                        $counterpart->fill([
                            'status' => $status,
                            'home_score' => $homeScore,
                            'away_score' => $awayScore,
                            'ht_home_score' => $htHomeScore ?? $counterpart->ht_home_score,
                            'ht_away_score' => $htAwayScore ?? $counterpart->ht_away_score,
                            'last_synced_at' => now(),
                            'external_payload' => array_merge(
                                is_array($counterpart->external_payload) ? $counterpart->external_payload : [],
                                is_array($row['raw'] ?? null) ? $row['raw'] : [],
                            ),
                        ])->save();
                    }

                    return 'updated';
                }
            }

            $created = $fixture === null;
            $fixture ??= new Fixture(['provider_id' => $providerId]);

            $fixture->fill([
                'provider_id' => $providerId,
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => $kickoff,
                'status' => $status,
                'minute' => is_numeric($row['minute'] ?? null) ? (int) $row['minute'] : null,
                'home_score' => $homeScore,
                'away_score' => $awayScore,
                'ht_home_score' => $htHomeScore,
                'ht_away_score' => $htAwayScore,
                'venue' => ($row['venue'] ?? null) ?: $fixture->venue,
                'round' => $row['league']['round'] ?? $fixture->round,
                'season' => $season,
                'sport' => $sport,
                'is_featured' => ((int) ($league->priority ?? 10)) <= 2,
                'is_demo' => false,
                'last_synced_at' => now(),
                'external_payload' => array_merge(
                    is_array($fixture->external_payload) ? $fixture->external_payload : [],
                    is_array($row['raw'] ?? null) ? $row['raw'] : [],
                ),
            ])->save();

            return $created ? 'created' : 'updated';
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveLeague(string $sport, array $data): League
    {
        $providerId = (string) ($data['provider_id'] ?? '');
        $name = trim((string) ($data['name'] ?? 'Unknown league'));
        $country = trim((string) ($data['country'] ?? '')) ?: null;

        $league = $providerId !== ''
            ? League::query()->where('provider_id', $providerId)->first()
            : null;

        if (! $league && $name !== '') {
            $league = League::query()
                ->where('sport', $sport)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($country !== null, fn ($query) => $query->where(
                    fn ($inner) => $inner->where('country', $country)->orWhereNull('country')->orWhere('country', ''),
                ))
                ->first();
        }

        if (! $league) {
            $league = new League([
                'provider_id' => $providerId !== '' ? $providerId : 'multi:'.$sport.':'.Str::slug($name),
            ]);
        }

        $league->fill([
            'name' => $league->exists && filled($league->name) ? $league->name : $name,
            'short_name' => filled($league->short_name) ? $league->short_name : ($data['short_name'] ?? $name),
            'country' => $league->country ?: $country,
            'sport' => $sport,
            'logo_url' => ($data['logo'] ?? null) ?: $league->logo_url,
            'season' => is_numeric($data['season'] ?? null) ? (int) $data['season'] : ($league->season ?? (int) config('football.season', 2026)),
            'is_active' => true,
            'priority' => $league->exists ? min((int) $league->priority, (int) ($data['priority'] ?? 10)) : (int) ($data['priority'] ?? 10),
            'external_payload' => array_merge(
                is_array($league->external_payload) ? $league->external_payload : [],
                ['multi_sport' => true, 'provider_id' => $providerId],
            ),
        ])->save();

        return $league;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveTeam(string $sport, array $data, ?string $leagueCountry = null): Team
    {
        $providerId = (string) ($data['provider_id'] ?? '');
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            throw new \InvalidArgumentException('Team name is required.');
        }

        $country = trim((string) ($data['country'] ?? $leagueCountry ?? '')) ?: null;

        $team = $providerId !== ''
            ? Team::query()->where('sport', $sport)->where('provider_id', $providerId)->first()
            : null;

        if (! $team && $name !== '') {
            $nameMatches = Team::query()
                ->where('sport', $sport)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);

            $preferred = (clone $nameMatches)
                ->when($country !== null, fn ($query) => $query->where(
                    fn ($inner) => $inner->where('country', $country)->orWhereNull('country')->orWhere('country', ''),
                ))
                ->get();

            if ($preferred->count() === 1) {
                $team = $preferred->first();
            } elseif ($preferred->isEmpty()) {
                $allCountries = $nameMatches->get();
                $team = $allCountries->count() === 1 ? $allCountries->first() : null;
            }
        }

        if (! $team) {
            $key = TeamNameKey::for($name);

            if ($key !== '') {
                $candidates = Team::query()->where('sport', $sport)->get();

                $filtered = $country !== null
                    ? $candidates->filter(fn (Team $candidate): bool => $candidate->country === $country
                        || blank($candidate->country))
                    : $candidates;

                $matches = $filtered->filter(
                    fn (Team $candidate): bool => TeamNameKey::matchesKey($key, TeamNameKey::for($candidate->name))
                        || TeamNameMatcher::matches($name, $candidate->name),
                );

                if ($matches->count() === 1) {
                    $team = $matches->first();
                } else {
                    $allMatches = $candidates->filter(
                        fn (Team $candidate): bool => TeamNameKey::matchesKey($key, TeamNameKey::for($candidate->name))
                            || TeamNameMatcher::matches($name, $candidate->name),
                    );

                    $team = $allMatches->count() === 1 ? $allMatches->first() : null;
                }
            }
        }

        if (! $team) {
            $slug = $this->uniqueSlug(Str::slug($name) ?: 'team');

            $team = new Team([
                'provider_id' => $providerId !== '' ? $providerId : null,
                'slug' => $slug,
            ]);
        }

        $team->fill([
            'name' => $team->exists && filled($team->name) ? $team->name : $name,
            'short_name' => filled($team->short_name) ? $team->short_name : ($data['short_name'] ?? Str::limit($name, 30, '')),
            'logo_url' => ($data['logo'] ?? null) ?: $team->logo_url,
            'country' => $team->country ?: $country,
            'sport' => $sport,
            'is_active' => true,
            'external_payload' => array_merge(
                is_array($team->external_payload) ? $team->external_payload : [],
                ['multi_sport' => true, 'provider_id' => $providerId],
            ),
        ])->save();

        return $team;
    }

    private function uniqueSlug(string $slug): string
    {
        $base = $slug;
        $suffix = 2;

        while (Team::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
