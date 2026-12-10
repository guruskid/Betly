<?php

namespace App\Services\Football;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class FootballDataOrgImporter
{
    public function __construct(private readonly TeamNameResolver $teams) {}

    /**
     * football-data.org competition codes → readable league names.
     *
     * @var array<string, array{name: string, country: ?string}>
     */
    private array $competitions = [
        'PL' => ['name' => 'Premier League', 'country' => 'England'],
        'ELC' => ['name' => 'EFL Championship', 'country' => 'England'],
        'PD' => ['name' => 'La Liga', 'country' => 'Spain'],
        'SA' => ['name' => 'Serie A', 'country' => 'Italy'],
        'BL1' => ['name' => 'Bundesliga', 'country' => 'Germany'],
        'FL1' => ['name' => 'Ligue 1', 'country' => 'France'],
        'DED' => ['name' => 'Eredivisie', 'country' => 'Netherlands'],
        'PPL' => ['name' => 'Primeira Liga', 'country' => 'Portugal'],
        'CL' => ['name' => 'UEFA Champions League', 'country' => 'Europe'],
        'BSA' => ['name' => 'Campeonato Brasileiro Série A', 'country' => 'Brazil'],
        'WC' => ['name' => 'FIFA World Cup', 'country' => 'World'],
        'EC' => ['name' => 'European Championship', 'country' => 'Europe'],
    ];

    /**
     * @return array{league: string, season: int, created: int, updated: int, scheduled: int, finished: int, skipped: int}
     */
    public function import(string $json, string $competition, int $season): array
    {
        $payload = json_decode($json, true);

        if (! is_array($payload) || ! is_array($payload['matches'] ?? null)) {
            throw new InvalidArgumentException('Invalid football-data.org payload.');
        }

        $competition = strtoupper(trim($competition));
        $meta = $this->competitions[$competition] ?? ['name' => $competition, 'country' => null];
        $league = $this->league($meta['name'], $meta['country'], $season, $competition);

        $created = 0;
        $updated = 0;
        $scheduled = 0;
        $finished = 0;
        $skipped = 0;

        foreach ($payload['matches'] as $match) {
            if (! is_array($match)) {
                $skipped++;

                continue;
            }

            $matchId = $match['id'] ?? null;
            $utcDate = $match['utcDate'] ?? null;
            $homeData = $match['homeTeam'] ?? [];
            $awayData = $match['awayTeam'] ?? [];
            $homeName = trim((string) ($homeData['name'] ?? ''));
            $awayName = trim((string) ($awayData['name'] ?? ''));

            if (! $matchId || ! $utcDate || $homeName === '' || $awayName === '') {
                $skipped++;

                continue;
            }

            try {
                $kickoff = Carbon::parse((string) $utcDate)->setTimezone(config('app.timezone'));
            } catch (\Throwable) {
                $skipped++;

                continue;
            }

            $home = $this->teams->resolve($homeName, $meta['country'], $homeData['crest'] ?? null);
            $away = $this->teams->resolve($awayName, $meta['country'], $awayData['crest'] ?? null);

            $status = $this->mapStatus((string) ($match['status'] ?? 'SCHEDULED'));
            $fullTime = $match['score']['fullTime'] ?? [];
            $halfTime = $match['score']['halfTime'] ?? [];
            $isFinished = $status === FixtureStatus::Finished;

            $providerId = 'football-data-org:'.$competition.':'.$matchId;

            $attributes = [
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => $kickoff,
                'status' => $status,
                'home_score' => $isFinished && is_numeric($fullTime['home'] ?? null) ? (int) $fullTime['home'] : null,
                'away_score' => $isFinished && is_numeric($fullTime['away'] ?? null) ? (int) $fullTime['away'] : null,
                'ht_home_score' => $isFinished && is_numeric($halfTime['home'] ?? null) ? (int) $halfTime['home'] : null,
                'ht_away_score' => $isFinished && is_numeric($halfTime['away'] ?? null) ? (int) $halfTime['away'] : null,
                'round' => isset($match['matchday']) ? 'Matchday '.$match['matchday'] : null,
                'season' => $season,
                'is_featured' => $league->priority <= 4,
                'is_demo' => false,
                'last_synced_at' => now(),
                'external_payload' => [
                    'source' => 'football-data.org',
                    'competition' => $competition,
                    'matchday' => $match['matchday'] ?? null,
                ],
            ];

            $fixture = Fixture::query()->where('provider_id', $providerId)->first();

            if (! $fixture) {
                $fixture = Fixture::query()
                    ->where('league_id', $league->id)
                    ->where('home_team_id', $home->id)
                    ->where('away_team_id', $away->id)
                    ->whereBetween('kickoff_at', [$kickoff->copy()->subDay(), $kickoff->copy()->addDay()])
                    ->first();
            }

            if ($fixture) {
                $fixture->fill($attributes)->save();
                $updated++;
            } else {
                Fixture::create($attributes + ['provider_id' => $providerId]);

                $status === FixtureStatus::Finished ? $finished++ : $scheduled++;
                $created++;
            }
        }

        return [
            'league' => $league->name,
            'season' => $season,
            'created' => $created,
            'updated' => $updated,
            'scheduled' => $scheduled,
            'finished' => $finished,
            'skipped' => $skipped,
        ];
    }

    private function league(string $name, ?string $country, int $season, string $competition): League
    {
        $league = League::query()->where('name', $name)->first();

        if ($league) {
            return $league;
        }

        return League::create([
            'provider_id' => 'football-data-org:'.$competition.':'.$season,
            'name' => $name,
            'short_name' => $name,
            'country' => $country,
            'season' => $season,
            'is_active' => true,
            'priority' => 10,
        ]);
    }

    private function mapStatus(string $status): FixtureStatus
    {
        return match (strtoupper($status)) {
            'IN_PLAY' => FixtureStatus::Live,
            'PAUSED' => FixtureStatus::Halftime,
            'FINISHED', 'AWARDED' => FixtureStatus::Finished,
            'POSTPONED', 'SUSPENDED' => FixtureStatus::Postponed,
            'CANCELLED' => FixtureStatus::Cancelled,
            default => FixtureStatus::Scheduled,
        };
    }
}
