<?php

namespace App\Services\Football;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class OpenFootballImporter
{
    public function __construct(private readonly TeamNameResolver $teams) {}

    /**
     * OpenFootball competition files → readable league names.
     *
     * @var array<string, array{name: string, country: ?string}>
     */
    private array $competitions = [
        'en.1' => ['name' => 'Premier League', 'country' => 'England'],
        'en.2' => ['name' => 'EFL Championship', 'country' => 'England'],
        'en.3' => ['name' => 'EFL League One', 'country' => 'England'],
        'en.4' => ['name' => 'EFL League Two', 'country' => 'England'],
        'es.1' => ['name' => 'La Liga', 'country' => 'Spain'],
        'es.2' => ['name' => 'Segunda Division', 'country' => 'Spain'],
        'it.1' => ['name' => 'Serie A', 'country' => 'Italy'],
        'it.2' => ['name' => 'Serie B', 'country' => 'Italy'],
        'de.1' => ['name' => 'Bundesliga', 'country' => 'Germany'],
        'de.2' => ['name' => '2. Bundesliga', 'country' => 'Germany'],
        'fr.1' => ['name' => 'Ligue 1', 'country' => 'France'],
        'fr.2' => ['name' => 'Ligue 2', 'country' => 'France'],
        'nl.1' => ['name' => 'Eredivisie', 'country' => 'Netherlands'],
        'pt.1' => ['name' => 'Primeira Liga', 'country' => 'Portugal'],
        'at.1' => ['name' => 'Austrian Bundesliga', 'country' => 'Austria'],
        'be.1' => ['name' => 'Belgian Pro League', 'country' => 'Belgium'],
        'gr.1' => ['name' => 'Super League Greece', 'country' => 'Greece'],
        'tr.1' => ['name' => 'Turkish Super Lig', 'country' => 'Turkey'],
        'sco.1' => ['name' => 'Scottish Premiership', 'country' => 'Scotland'],
        'at.2' => ['name' => 'Austrian 2. Liga', 'country' => 'Austria'],
        'au.1' => ['name' => 'A-League', 'country' => 'Australia'],
        'dz.1' => ['name' => 'Algerian Ligue 1', 'country' => 'Algeria'],
        'eg.1' => ['name' => 'Egyptian Premier League', 'country' => 'Egypt'],
        'ma.1' => ['name' => 'Botola Pro', 'country' => 'Morocco'],
        'mx.1' => ['name' => 'Liga MX', 'country' => 'Mexico'],
        'uefa.cl' => ['name' => 'UEFA Champions League', 'country' => 'Europe'],
    ];

    /**
     * Import an OpenFootball JSON payload (results and upcoming fixtures).
     *
     * @return array{league: string, season: int, scheduled: int, finished: int, updated: int, skipped: int}
     */
    public function import(string $json, string $competition, int $season): array
    {
        $payload = json_decode($json, true);

        if (! is_array($payload) || ! is_array($payload['matches'] ?? null)) {
            throw new InvalidArgumentException('Invalid OpenFootball JSON payload.');
        }

        $competition = strtolower(trim($competition));
        $meta = $this->competitions[$competition] ?? [
            'name' => (string) ($payload['name'] ?? strtoupper($competition)),
            'country' => null,
        ];

        $league = $this->league($meta['name'], $meta['country'], $season, $competition);

        $scheduled = 0;
        $finished = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($payload['matches'] as $match) {
            if (! is_array($match)) {
                $skipped++;

                continue;
            }

            $date = trim((string) ($match['date'] ?? ''));
            $homeName = trim((string) ($match['team1'] ?? ''));
            $awayName = trim((string) ($match['team2'] ?? ''));

            if ($date === '' || $homeName === '' || $awayName === '') {
                $skipped++;

                continue;
            }

            try {
                $time = trim((string) ($match['time'] ?? '')) ?: '15:00';
                $kickoff = Carbon::parse($date.' '.$time);
            } catch (Throwable) {
                $skipped++;

                continue;
            }

            $home = $this->teams->resolve($homeName, $meta['country']);
            $away = $this->teams->resolve($awayName, $meta['country']);

            $score = $match['score']['ft'] ?? null;
            $halfTime = $match['score']['ht'] ?? null;
            $isFinished = is_array($score)
                && count($score) === 2
                && is_numeric($score[0] ?? null)
                && is_numeric($score[1] ?? null);

            $providerId = 'openfootball:'.$competition.':'.$date.'__'.Str::slug($homeName).'__'.Str::slug($awayName);

            $attributes = [
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => $kickoff,
                'status' => $isFinished ? FixtureStatus::Finished : FixtureStatus::Scheduled,
                'home_score' => $isFinished ? (int) $score[0] : null,
                'away_score' => $isFinished ? (int) $score[1] : null,
                'ht_home_score' => is_array($halfTime) && is_numeric($halfTime[0] ?? null) ? (int) $halfTime[0] : null,
                'ht_away_score' => is_array($halfTime) && is_numeric($halfTime[1] ?? null) ? (int) $halfTime[1] : null,
                'round' => $match['round'] ?? null,
                'season' => $season,
                'is_featured' => $league->priority <= 4,
                'last_synced_at' => now(),
                'external_payload' => [
                    'source' => 'openfootball',
                    'competition' => $competition,
                    'round' => $match['round'] ?? null,
                ],
            ];

            // Another provider may already hold this fixture. Match it by teams
            // and kickoff so importing two sources never duplicates a game.
            $fixture = Fixture::query()->where('provider_id', $providerId)->first()
                ?? Fixture::query()
                    ->where('league_id', $league->id)
                    ->where('home_team_id', $home->id)
                    ->where('away_team_id', $away->id)
                    ->whereBetween('kickoff_at', [$kickoff->copy()->subDay(), $kickoff->copy()->addDay()])
                    ->first();

            if ($fixture) {
                $fixture->fill($attributes)->save();
            } else {
                $fixture = Fixture::create($attributes + ['provider_id' => $providerId]);
            }

            if ($fixture->wasRecentlyCreated) {
                $isFinished ? $finished++ : $scheduled++;
            } else {
                $updated++;
            }
        }

        return [
            'league' => $league->name,
            'season' => $season,
            'scheduled' => $scheduled,
            'finished' => $finished,
            'updated' => $updated,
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
            'provider_id' => 'openfootball:'.$competition.':'.$season,
            'name' => $name,
            'short_name' => $name,
            'country' => $country,
            'season' => $season,
            'is_active' => true,
            'priority' => 10,
        ]);
    }
}
