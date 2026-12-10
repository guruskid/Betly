<?php

namespace App\Services\Football;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\MatchStatistic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class FootballCsvImporter
{
    public function __construct(private readonly TeamNameResolver $teams) {}

    /**
     * Football-Data.co.uk division codes → readable league names.
     *
     * @var array<string, array{name: string, country: ?string}>
     */
    private array $divisions = [
        'E0' => ['name' => 'Premier League', 'country' => 'England'],
        'E1' => ['name' => 'EFL Championship', 'country' => 'England'],
        'E2' => ['name' => 'EFL League One', 'country' => 'England'],
        'E3' => ['name' => 'EFL League Two', 'country' => 'England'],
        'EC' => ['name' => 'National League', 'country' => 'England'],
        'SC0' => ['name' => 'Scottish Premiership', 'country' => 'Scotland'],
        'SC1' => ['name' => 'Scottish Championship', 'country' => 'Scotland'],
        'D1' => ['name' => 'Bundesliga', 'country' => 'Germany'],
        'D2' => ['name' => '2. Bundesliga', 'country' => 'Germany'],
        'SP1' => ['name' => 'La Liga', 'country' => 'Spain'],
        'SP2' => ['name' => 'Segunda Division', 'country' => 'Spain'],
        'I1' => ['name' => 'Serie A', 'country' => 'Italy'],
        'I2' => ['name' => 'Serie B', 'country' => 'Italy'],
        'F1' => ['name' => 'Ligue 1', 'country' => 'France'],
        'F2' => ['name' => 'Ligue 2', 'country' => 'France'],
        'N1' => ['name' => 'Eredivisie', 'country' => 'Netherlands'],
        'B1' => ['name' => 'Belgian Pro League', 'country' => 'Belgium'],
        'P1' => ['name' => 'Primeira Liga', 'country' => 'Portugal'],
        'T1' => ['name' => 'Super Lig', 'country' => 'Turkey'],
        'G1' => ['name' => 'Super League', 'country' => 'Greece'],
    ];

    /**
     * Import a Football-Data.co.uk CSV payload.
     *
     * @return array{imported: int, updated: int, skipped: int, league: string, season: int}
     */
    public function import(string $csv, string $division, int $season): array
    {
        $division = strtoupper(trim($division));
        $meta = $this->divisions[$division] ?? ['name' => $division, 'country' => null];
        $league = $this->league($meta['name'], $meta['country'], $season, $division);

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new InvalidArgumentException('Could not open a temporary stream for the CSV.');
        }

        fwrite($stream, $csv);
        rewind($stream);

        $header = fgetcsv($stream);

        if ($header === false) {
            fclose($stream);

            return ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'league' => $league->name, 'season' => $season];
        }

        $header = array_map(
            fn (mixed $column): string => trim(ltrim((string) $column, "\xEF\xBB\xBF")),
            $header,
        );

        foreach (['Date', 'HomeTeam', 'AwayTeam', 'FTHG', 'FTAG'] as $required) {
            if (! in_array($required, $header, true)) {
                fclose($stream);

                throw new InvalidArgumentException("CSV is missing the {$required} column.");
            }
        }

        $imported = 0;
        $updated = 0;
        $skipped = 0;

        while (($row = fgetcsv($stream)) !== false) {
            if (count($row) < count($header)) {
                $row = array_pad($row, count($header), '');
            }

            $data = [];

            foreach ($header as $index => $column) {
                $data[$column] = $row[$index] ?? '';
            }

            $date = $this->parseDate((string) ($data['Date'] ?? ''));
            $homeName = trim((string) ($data['HomeTeam'] ?? ''));
            $awayName = trim((string) ($data['AwayTeam'] ?? ''));
            $homeGoals = $data['FTHG'] ?? '';
            $awayGoals = $data['FTAG'] ?? '';

            if ($date === null || $homeName === '' || $awayName === '' || ! is_numeric($homeGoals) || ! is_numeric($awayGoals)) {
                $skipped++;

                continue;
            }

            $time = trim((string) ($data['Time'] ?? '')) ?: '15:00';
            $kickoff = Carbon::parse($date.' '.$time);

            $home = $this->teams->resolve($homeName, $meta['country']);
            $away = $this->teams->resolve($awayName, $meta['country']);

            $providerId = 'csv:'.$division.':'.$season.':'.$date.'__'.Str::slug($homeName).'__'.Str::slug($awayName);

            // Prefer an existing provider fixture for the same meeting. This
            // enriches live/finished provider rows with historical odds and
            // statistics instead of creating a duplicate for the same match.
            $fixture = Fixture::query()
                ->where('league_id', $league->id)
                ->where('home_team_id', $home->id)
                ->where('away_team_id', $away->id)
                ->whereBetween('kickoff_at', [$kickoff->copy()->subDay(), $kickoff->copy()->addDay()])
                ->first();

            $isNew = $fixture === null;
            $fixture ??= new Fixture(['provider_id' => $providerId]);
            $existingPayload = $fixture->external_payload ?? [];

            $fixture->fill([
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => $kickoff,
                'status' => FixtureStatus::Finished,
                'home_score' => (int) $homeGoals,
                'away_score' => (int) $awayGoals,
                'ht_home_score' => is_numeric($data['HTHG'] ?? '') ? (int) $data['HTHG'] : null,
                'ht_away_score' => is_numeric($data['HTAG'] ?? '') ? (int) $data['HTAG'] : null,
                'season' => $season,
                'is_featured' => false,
                'last_synced_at' => now(),
                'external_payload' => array_merge($existingPayload, [
                    'source' => 'football-data.co.uk',
                    'division' => $division,
                    'odds' => array_filter([
                        'home' => $this->numeric($data['AvgH'] ?? $data['B365H'] ?? null),
                        'draw' => $this->numeric($data['AvgD'] ?? $data['B365D'] ?? null),
                        'away' => $this->numeric($data['AvgA'] ?? $data['B365A'] ?? null),
                        'over_2_5' => $this->numeric($data['Avg>2.5'] ?? $data['B365>2.5'] ?? null),
                        'under_2_5' => $this->numeric($data['Avg<2.5'] ?? $data['B365<2.5'] ?? null),
                    ], fn (mixed $value): bool => $value !== null),
                ]),
            ])->save();

            $this->storeStatistics($fixture, $home->id, $away->id, $data);
            $isNew ? $imported++ : $updated++;
        }

        fclose($stream);

        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'league' => $league->name,
            'season' => $season,
        ];
    }

    private function league(string $name, ?string $country, int $season, string $division): League
    {
        $league = League::query()->where('name', $name)->first();

        if ($league) {
            return $league;
        }

        return League::create([
            'provider_id' => 'csv:'.$division.':'.$season,
            'name' => $name,
            'short_name' => $name,
            'country' => $country,
            'season' => $season,
            'is_active' => true,
            'priority' => 10,
        ]);
    }

    /**
     * Persist the richer CSV match statistics so training can use xG, shots,
     * corners and cards instead of goals alone.
     *
     * @param  array<string, string>  $data
     */
    private function storeStatistics(Fixture $fixture, int $homeId, int $awayId, array $data): void
    {
        $rows = [
            [$homeId, true, 'HxG', 'HS', 'HST', 'HC', 'HY', 'HR', 'HF'],
            [$awayId, false, 'AxG', 'AS', 'AST', 'AC', 'AY', 'AR', 'AF'],
        ];

        foreach ($rows as [$teamId, $isHome, $xgKey, $shotsKey, $onTargetKey, $cornersKey, $yellowKey, $redKey, $foulsKey]) {
            MatchStatistic::updateOrCreate(
                ['fixture_id' => $fixture->id, 'team_id' => $teamId],
                [
                    'is_home' => $isHome,
                    'xg' => $this->numeric($data[$xgKey] ?? null),
                    'shots' => is_numeric($data[$shotsKey] ?? null) ? (int) $data[$shotsKey] : null,
                    'shots_on_target' => is_numeric($data[$onTargetKey] ?? null) ? (int) $data[$onTargetKey] : null,
                    'corners' => is_numeric($data[$cornersKey] ?? null) ? (int) $data[$cornersKey] : null,
                    'yellow_cards' => is_numeric($data[$yellowKey] ?? null) ? (int) $data[$yellowKey] : null,
                    'red_cards' => is_numeric($data[$redKey] ?? null) ? (int) $data[$redKey] : null,
                    'fouls' => is_numeric($data[$foulsKey] ?? null) ? (int) $data[$foulsKey] : null,
                ],
            );
        }
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);

        foreach (['d/m/Y', 'd/m/y', 'Y-m-d'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->toDateString();
            } catch (Throwable) {
                // Try the next format.
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function numeric(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
