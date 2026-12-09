<?php

namespace App\Services\Football;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class EspnImporter
{
    public function __construct(private readonly TeamNameResolver $teams) {}

    /**
     * ESPN league slugs → readable league names.
     *
     * @var array<string, array{name: string, country: ?string}>
     */
    private array $leagues = [
        'uefa.champions' => ['name' => 'UEFA Champions League', 'country' => 'Europe'],
        'uefa.europa' => ['name' => 'UEFA Europa League', 'country' => 'Europe'],
        'uefa.europa.conf' => ['name' => 'UEFA Europa Conference League', 'country' => 'Europe'],
        'eng.2' => ['name' => 'EFL Championship', 'country' => 'England'],
        'eng.3' => ['name' => 'EFL League One', 'country' => 'England'],
        'eng.4' => ['name' => 'EFL League Two', 'country' => 'England'],
        'eng.5' => ['name' => 'National League', 'country' => 'England'],
        'eng.trophy' => ['name' => 'EFL Trophy', 'country' => 'England'],
        'sco.1' => ['name' => 'Scottish Premiership', 'country' => 'Scotland'],
        'eng.1' => ['name' => 'Premier League', 'country' => 'England'],
        'esp.1' => ['name' => 'La Liga', 'country' => 'Spain'],
        'ger.1' => ['name' => 'Bundesliga', 'country' => 'Germany'],
        'ita.1' => ['name' => 'Serie A', 'country' => 'Italy'],
        'fra.1' => ['name' => 'Ligue 1', 'country' => 'France'],
        'ned.1' => ['name' => 'Eredivisie', 'country' => 'Netherlands'],
        'por.1' => ['name' => 'Primeira Liga', 'country' => 'Portugal'],
        'tur.1' => ['name' => 'Turkish Super Lig', 'country' => 'Turkey'],
        'bel.1' => ['name' => 'Belgian Pro League', 'country' => 'Belgium'],
        'gre.1' => ['name' => 'Super League Greece', 'country' => 'Greece'],
        'aut.1' => ['name' => 'Austrian Bundesliga', 'country' => 'Austria'],
        'den.1' => ['name' => 'Danish Superliga', 'country' => 'Denmark'],
        'nor.1' => ['name' => 'Eliteserien', 'country' => 'Norway'],
        'swe.1' => ['name' => 'Allsvenskan', 'country' => 'Sweden'],
        'rus.1' => ['name' => 'Russian Premier League', 'country' => 'Russia'],
        'mex.1' => ['name' => 'Liga MX', 'country' => 'Mexico'],
        'usa.1' => ['name' => 'MLS', 'country' => 'USA'],
        'bra.1' => ['name' => 'Brasileirao Serie A', 'country' => 'Brazil'],
        'arg.1' => ['name' => 'Liga Profesional', 'country' => 'Argentina'],
        'chi.1' => ['name' => 'Primera Division Chile', 'country' => 'Chile'],
        'col.1' => ['name' => 'Categoria Primera A', 'country' => 'Colombia'],
        'per.1' => ['name' => 'Liga 1 Peru', 'country' => 'Peru'],
        'uru.1' => ['name' => 'Primera Division Uruguay', 'country' => 'Uruguay'],
        'ecu.1' => ['name' => 'LigaPro Ecuador', 'country' => 'Ecuador'],
        'par.1' => ['name' => 'Primera Division Paraguay', 'country' => 'Paraguay'],
        'jpn.1' => ['name' => 'J1 League', 'country' => 'Japan'],
        'chn.1' => ['name' => 'Chinese Super League', 'country' => 'China'],
        'aus.1' => ['name' => 'A-League', 'country' => 'Australia'],
        'ksa.1' => ['name' => 'Saudi Pro League', 'country' => 'Saudi Arabia'],
        'rsa.1' => ['name' => 'South African Premiership', 'country' => 'South Africa'],
        'ind.1' => ['name' => 'Indian Super League', 'country' => 'India'],
        'esp.2' => ['name' => 'Segunda Division', 'country' => 'Spain'],
        'ita.2' => ['name' => 'Serie B', 'country' => 'Italy'],
        'ger.2' => ['name' => '2. Bundesliga', 'country' => 'Germany'],
        'fra.2' => ['name' => 'Ligue 2', 'country' => 'France'],
        'ned.2' => ['name' => 'Eerste Divisie', 'country' => 'Netherlands'],
    ];

    /**
     * @return array{league: string, created: int, updated: int, scheduled: int, finished: int, skipped: int}
     */
    public function import(string $json, string $slug, int $season): array
    {
        $payload = json_decode($json, true);

        if (! is_array($payload) || ! is_array($payload['events'] ?? null)) {
            throw new InvalidArgumentException('Invalid ESPN payload.');
        }

        $slug = strtolower(trim($slug));
        $meta = $this->leagues[$slug] ?? ['name' => $slug, 'country' => null];
        $league = $this->league($meta['name'], $meta['country'], $season, $slug);

        $created = 0;
        $updated = 0;
        $scheduled = 0;
        $finished = 0;
        $skipped = 0;

        foreach ($payload['events'] as $event) {
            if (! is_array($event)) {
                $skipped++;

                continue;
            }

            $eventId = $event['id'] ?? null;
            $date = $event['date'] ?? null;
            $competition = $event['competitions'][0] ?? [];
            $competitors = $competition['competitors'] ?? [];

            if (! $eventId || ! $date || ! is_array($competitors) || count($competitors) < 2) {
                $skipped++;

                continue;
            }

            try {
                $kickoff = Carbon::parse((string) $date)->setTimezone(config('app.timezone'));
            } catch (\Throwable) {
                $skipped++;

                continue;
            }

            $home = $away = null;
            $homeScore = $awayScore = null;

            foreach ($competitors as $competitor) {
                if (! is_array($competitor)) {
                    continue;
                }

                $teamData = $competitor['team'] ?? [];
                $name = trim((string) ($teamData['displayName'] ?? $teamData['name'] ?? ''));

                if ($name === '') {
                    continue;
                }

                $team = $this->teams->resolve($name, $meta['country'], $teamData['logo'] ?? null);
                $score = is_numeric($competitor['score'] ?? null) ? (int) $competitor['score'] : null;

                if (($competitor['homeAway'] ?? '') === 'home') {
                    $home = $team;
                    $homeScore = $score;
                } else {
                    $away = $team;
                    $awayScore = $score;
                }
            }

            if (! $home || ! $away) {
                $skipped++;

                continue;
            }

            $statusType = $competition['status']['type'] ?? [];
            $status = $this->mapStatus($statusType);
            $isFinished = $status === FixtureStatus::Finished;
            $providerId = 'espn:'.$slug.':'.$eventId;

            $attributes = [
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => $kickoff,
                'status' => $status,
                'home_score' => $isFinished ? $homeScore : null,
                'away_score' => $isFinished ? $awayScore : null,
                'ht_home_score' => null,
                'ht_away_score' => null,
                'venue' => $competition['venue']['fullName'] ?? null,
                'round' => $competition['altGameNote'] ?? ($event['season']['slug'] ?? null),
                'season' => $season,
                'is_featured' => $league->priority <= 4,
                'last_synced_at' => now(),
                'external_payload' => [
                    'source' => 'espn',
                    'league' => $slug,
                    'event_id' => (string) $eventId,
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
            'created' => $created,
            'updated' => $updated,
            'scheduled' => $scheduled,
            'finished' => $finished,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<string, mixed>  $statusType
     */
    private function mapStatus(array $statusType): FixtureStatus
    {
        $name = strtoupper((string) ($statusType['name'] ?? ''));
        $completed = (bool) ($statusType['completed'] ?? false);

        return match (true) {
            str_contains($name, 'HALFTIME') || str_contains($name, 'HALF_TIME') => FixtureStatus::Halftime,
            str_contains($name, 'FINAL') || str_contains($name, 'FULL_TIME') || $completed => FixtureStatus::Finished,
            str_contains($name, 'POSTPONED') => FixtureStatus::Postponed,
            str_contains($name, 'CANCELED') || str_contains($name, 'CANCELLED') => FixtureStatus::Cancelled,
            str_contains($name, 'IN_PROGRESS') || str_contains($name, 'FIRST_HALF') || str_contains($name, 'SECOND_HALF') => FixtureStatus::Live,
            default => FixtureStatus::Scheduled,
        };
    }

    private function league(string $name, ?string $country, int $season, string $slug): League
    {
        $league = League::query()->where('name', $name)->first();

        if ($league) {
            return $league;
        }

        return League::create([
            'provider_id' => 'espn:'.$slug.':'.$season,
            'name' => $name,
            'short_name' => $name,
            'country' => $country,
            'season' => $season,
            'is_active' => true,
            'priority' => 10,
        ]);
    }
}
