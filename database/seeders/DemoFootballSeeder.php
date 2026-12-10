<?php

namespace Database\Seeders;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\LeagueStanding;
use App\Models\MatchStatistic;
use App\Models\Team;
use App\Models\TeamForm;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Creates a transparent demo dataset for local evaluation when no football
 * data provider credentials are configured. Runtime data is always synced
 * from the configured provider; nothing here is used in production sync.
 */
class DemoFootballSeeder extends Seeder
{
    /**
     * Teams bundled with a real crest PNG in public/images/teams.
     *
     * @var array<int, string>
     */
    private array $realCrestSlugs = [
        'arsenal', 'liverpool', 'manchester-city', 'chelsea', 'tottenham-hotspur',
        'manchester-united', 'newcastle-united', 'aston-villa',
        'real-madrid', 'barcelona', 'atletico-madrid', 'athletic-club', 'real-sociedad',
        'villarreal', 'real-betis', 'sevilla',
        'inter-milan', 'ac-milan', 'juventus', 'napoli', 'atalanta', 'roma', 'lazio', 'fiorentina',
        'bayern-munich', 'bayer-leverkusen', 'borussia-dortmund', 'rb-leipzig',
        'eintracht-frankfurt', 'stuttgart', 'wolfsburg', 'freiburg',
        'paris-saint-germain', 'marseille', 'monaco', 'lille', 'lyon', 'nice', 'lens', 'rennes',
    ];

    /** @var array<string, array{country: string, color: string, teams: array<int, string>}> */
    private array $catalogue = [
        'Premier League' => [
            'country' => 'England',
            'color' => '#3D195B',
            'teams' => ['Arsenal', 'Liverpool', 'Manchester City', 'Chelsea', 'Tottenham Hotspur', 'Manchester United', 'Newcastle United', 'Aston Villa'],
        ],
        'La Liga' => [
            'country' => 'Spain',
            'color' => '#EE8707',
            'teams' => ['Real Madrid', 'Barcelona', 'Atletico Madrid', 'Athletic Club', 'Real Sociedad', 'Villarreal', 'Real Betis', 'Sevilla'],
        ],
        'Serie A' => [
            'country' => 'Italy',
            'color' => '#0B6FB4',
            'teams' => ['Inter Milan', 'AC Milan', 'Juventus', 'Napoli', 'Atalanta', 'Roma', 'Lazio', 'Fiorentina'],
        ],
        'Bundesliga' => [
            'country' => 'Germany',
            'color' => '#D20515',
            'teams' => ['Bayern Munich', 'Bayer Leverkusen', 'Borussia Dortmund', 'RB Leipzig', 'Eintracht Frankfurt', 'Stuttgart', 'Wolfsburg', 'Freiburg'],
        ],
        'Ligue 1' => [
            'country' => 'France',
            'color' => '#091C3E',
            'teams' => ['Paris Saint-Germain', 'Marseille', 'Monaco', 'Lille', 'Lyon', 'Nice', 'Lens', 'Rennes'],
        ],
        'NPFL' => [
            'country' => 'Nigeria',
            'color' => '#008751',
            'teams' => ['Enyimba', 'Rangers International', 'Remo Stars', 'Rivers United', 'Shooting Stars', 'Lobi Stars', 'Kano Pillars', 'Plateau United'],
        ],
    ];

    public function run(): void
    {
        if (Fixture::query()->exists()) {
            $this->command?->info('Fixtures already exist — demo dataset skipped.');

            return;
        }

        $this->ensureDirectories();

        foreach ($this->catalogue as $leagueName => $meta) {
            $league = League::create([
                'name' => $leagueName,
                'short_name' => $leagueName,
                'country' => $meta['country'],
                'logo_url' => '/images/leagues/'.Str::slug($leagueName).'.svg',
                'season' => (int) config('football.season', 2026),
                'is_active' => true,
                'priority' => array_search($leagueName, array_keys($this->catalogue), true) + 1,
                'is_demo' => true,
                'external_payload' => ['demo' => true],
            ]);

            $this->writeLeagueCrest($leagueName, $meta['color']);

            $teams = collect($meta['teams'])->map(function (string $name, int $index) use ($meta): Team {
                $slug = Str::slug($name);
                $hasRealCrest = in_array($slug, $this->realCrestSlugs, true)
                    && File::exists(public_path('images/teams/'.$slug.'.png'));

                $team = Team::create([
                    'name' => $name,
                    'short_name' => $this->shortName($name),
                    'slug' => $slug,
                    'country' => $meta['country'],
                    'logo_url' => '/images/teams/'.$slug.($hasRealCrest ? '.png' : '.svg'),
                    'is_active' => true,
                    'is_demo' => true,
                    'external_payload' => ['demo' => true],
                ]);

                if (! $hasRealCrest) {
                    $this->writeTeamCrest($team, $index, $meta['color']);
                }

                return $team;
            });

            $this->seedLeagueHistory($league, $teams);
            $this->seedUpcomingFixtures($league, $teams);
        }

        $this->command?->info('Demo dataset created: 6 leagues, 48 teams, 300+ historical matches.');
    }

    /**
     * @param  Collection<int, Team>  $teams
     */
    private function seedLeagueHistory(League $league, Collection $teams): void
    {
        $pairings = [];

        foreach ($teams as $homeIndex => $homeTeam) {
            foreach ($teams as $awayIndex => $awayTeam) {
                if ($homeIndex === $awayIndex) {
                    continue;
                }

                $pairings[] = [$homeTeam, $awayTeam, $homeIndex, $awayIndex];
            }
        }

        $random = new Randomizer(new Mt19937(crc32($league->name.'-schedule')));
        $pairings = $random->shuffleArray($pairings);

        $matchCount = count($pairings);
        $seasonStart = now()->subDays(200)->startOfDay();
        $table = [];

        foreach ($pairings as $index => [$homeTeam, $awayTeam, $homeIndex, $awayIndex]) {
            $playedAt = $seasonStart->copy()->addDays((int) floor($index * 194 / max(1, $matchCount - 1)))
                ->setTime(13 + ($index % 4) * 2, ($index % 2) * 30);
            $rng = new Randomizer(new Mt19937(crc32($league->name.$homeTeam->name.$awayTeam->name.$index)));

            $homeLambda = $this->expectedGoals($homeIndex, $awayIndex, true);
            $awayLambda = $this->expectedGoals($awayIndex, $homeIndex, false);
            $homeGoals = $this->poisson($homeLambda, $rng);
            $awayGoals = $this->poisson($awayLambda, $rng);

            $htHome = $this->splitHalfTimeGoals($homeGoals, $rng);
            $htAway = $this->splitHalfTimeGoals($awayGoals, $rng);

            $fixture = Fixture::create([
                'league_id' => $league->id,
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'kickoff_at' => $playedAt,
                'status' => FixtureStatus::Finished,
                'home_score' => $homeGoals,
                'away_score' => $awayGoals,
                'ht_home_score' => $htHome,
                'ht_away_score' => $htAway,
                'venue' => $homeTeam->name.' Stadium',
                'round' => 'Round '.(int) floor($index / 8) + 1,
                'season' => (int) config('football.season', 2026),
                'last_synced_at' => now(),
                'is_demo' => true,
                'external_payload' => ['demo' => true, 'synthetic_result' => true],
            ]);

            $this->createStatistics($fixture, $homeTeam, $awayTeam, $homeIndex, $awayIndex, $homeGoals, $awayGoals, $rng);
            $this->createFormEntries($fixture, $homeTeam, $awayTeam, $homeGoals, $awayGoals, $playedAt);
            $this->accumulateTable($table, $homeTeam, $awayTeam, $homeGoals, $awayGoals);
        }

        $this->writeStandings($league, $table);
    }

    /**
     * @param  Collection<int, Team>  $teams
     */
    private function seedUpcomingFixtures(League $league, Collection $teams): void
    {
        $templates = [[0, 1], [2, 3], [4, 5], [6, 7], [1, 4], [5, 2], [3, 6], [7, 0]];
        $kickoffs = ['13:00', '15:30', '18:00', '20:00'];

        foreach ($templates as $index => [$homeIndex, $awayIndex]) {
            $dayOffset = 1 + intdiv($index, 2);
            $time = $kickoffs[$index % 4];

            Fixture::create([
                'league_id' => $league->id,
                'home_team_id' => $teams[$homeIndex]->id,
                'away_team_id' => $teams[$awayIndex]->id,
                'kickoff_at' => now()->addDays($dayOffset)->setTimeFromTimeString($time),
                'status' => FixtureStatus::Scheduled,
                'venue' => $teams[$homeIndex]->name.' Stadium',
                'round' => 'Round '.(int) floor(($index + 32) / 8) + 1,
                'season' => (int) config('football.season', 2026),
                'is_featured' => $index < 2 && $league->priority <= 4,
                'last_synced_at' => now(),
                'is_demo' => true,
                'external_payload' => ['demo' => true],
            ]);
        }
    }

    private function expectedGoals(int $attackIndex, int $defenceIndex, bool $isHome): float
    {
        $attack = 1.48 - ($attackIndex * 0.075);
        $defence = 0.74 + ($defenceIndex * 0.0525);
        $goals = 1.32 * $attack * $defence;
        $goals *= $isHome ? 1.14 : 1.0;

        return max(0.35, min(3.8, $goals));
    }

    private function poisson(float $lambda, Randomizer $random): int
    {
        $limit = exp(-$lambda);
        $product = 1.0;
        $count = 0;

        do {
            $count++;
            $product *= $random->getFloat(0.000001, 0.999999);
        } while ($product > $limit && $count < 9);

        return $count - 1;
    }

    private function splitHalfTimeGoals(int $goals, Randomizer $random): int
    {
        if ($goals === 0) {
            return 0;
        }

        $halfTime = 0;
        for ($goal = 0; $goal < $goals; $goal++) {
            if ($random->getInt(1, 100) <= 44) {
                $halfTime++;
            }
        }

        return $halfTime;
    }

    private function createStatistics(Fixture $fixture, Team $homeTeam, Team $awayTeam, int $homeIndex, int $awayIndex, int $homeGoals, int $awayGoals, Randomizer $random): void
    {
        $strengthGap = ($homeIndex - $awayIndex) * 2.1;
        $homePossession = (int) max(34, min(66, 51 - $strengthGap + $random->getInt(-3, 3)));

        $this->storeTeamStatistics($fixture, $homeTeam, true, $homePossession, $homeGoals, $random);
        $this->storeTeamStatistics($fixture, $awayTeam, false, 100 - $homePossession, $awayGoals, $random);
    }

    private function storeTeamStatistics(Fixture $fixture, Team $team, bool $isHome, int $possession, int $goals, Randomizer $random): void
    {
        $shots = max(2, $goals * 3 + $random->getInt(2, 8));

        MatchStatistic::create([
            'fixture_id' => $fixture->id,
            'team_id' => $team->id,
            'is_home' => $isHome,
            'possession' => $possession,
            'shots' => $shots,
            'shots_on_target' => min($shots, $goals + $random->getInt(1, 4)),
            'shots_off_target' => max(0, $shots - $goals - 2),
            'corners' => $random->getInt(2, 9),
            'yellow_cards' => $random->getInt(0, 4),
            'red_cards' => $random->getInt(0, 100) <= 4 ? 1 : 0,
            'fouls' => $random->getInt(7, 17),
            'offsides' => $random->getInt(0, 5),
            'xg' => max(0.2, round(($goals * 0.82) + $random->getFloat(-0.55, 0.95), 2)),
            'passes' => $random->getInt(320, 640),
            'pass_accuracy' => $random->getFloat(72.0, 91.0),
        ]);
    }

    private function createFormEntries(Fixture $fixture, Team $homeTeam, Team $awayTeam, int $homeGoals, int $awayGoals, mixed $playedAt): void
    {
        $rows = [
            [$homeTeam, true, $homeGoals, $awayGoals, $awayTeam->id],
            [$awayTeam, false, $awayGoals, $homeGoals, $homeTeam->id],
        ];

        foreach ($rows as [$team, $isHome, $goalsFor, $goalsAgainst, $opponentId]) {
            $result = $goalsFor > $goalsAgainst ? 'W' : ($goalsFor === $goalsAgainst ? 'D' : 'L');

            TeamForm::create([
                'team_id' => $team->id,
                'league_id' => $fixture->league_id,
                'fixture_id' => $fixture->id,
                'opponent_id' => $opponentId,
                'played_at' => $playedAt,
                'is_home' => $isHome,
                'result' => $result,
                'goals_for' => $goalsFor,
                'goals_against' => $goalsAgainst,
                'points' => $result === 'W' ? 3 : ($result === 'D' ? 1 : 0),
                'xg_for' => null,
                'xg_against' => null,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, int>>  $table
     */
    private function accumulateTable(array &$table, Team $homeTeam, Team $awayTeam, int $homeGoals, int $awayGoals): void
    {
        foreach ([$homeTeam, $awayTeam] as $team) {
            $table[$team->id] ??= [
                'team_id' => $team->id,
                'played' => 0,
                'won' => 0,
                'drawn' => 0,
                'lost' => 0,
                'goals_for' => 0,
                'goals_against' => 0,
                'points' => 0,
            ];
        }

        $table[$homeTeam->id]['played']++;
        $table[$awayTeam->id]['played']++;
        $table[$homeTeam->id]['goals_for'] += $homeGoals;
        $table[$homeTeam->id]['goals_against'] += $awayGoals;
        $table[$awayTeam->id]['goals_for'] += $awayGoals;
        $table[$awayTeam->id]['goals_against'] += $homeGoals;

        if ($homeGoals > $awayGoals) {
            $table[$homeTeam->id]['won']++;
            $table[$homeTeam->id]['points'] += 3;
            $table[$awayTeam->id]['lost']++;
        } elseif ($homeGoals < $awayGoals) {
            $table[$awayTeam->id]['won']++;
            $table[$awayTeam->id]['points'] += 3;
            $table[$homeTeam->id]['lost']++;
        } else {
            $table[$homeTeam->id]['drawn']++;
            $table[$awayTeam->id]['drawn']++;
            $table[$homeTeam->id]['points']++;
            $table[$awayTeam->id]['points']++;
        }
    }

    /**
     * @param  array<int, array<string, int>>  $table
     */
    private function writeStandings(League $league, array $table): void
    {
        $ordered = collect($table)
            ->sortBy([
                fn (array $row) => -$row['points'],
                fn (array $row) => -($row['goals_for'] - $row['goals_against']),
                fn (array $row) => -$row['goals_for'],
            ])
            ->values();

        foreach ($ordered as $position => $row) {
            LeagueStanding::create([
                'league_id' => $league->id,
                'team_id' => $row['team_id'],
                'season' => (int) config('football.season', 2026),
                'position' => $position + 1,
                'played' => $row['played'],
                'won' => $row['won'],
                'drawn' => $row['drawn'],
                'lost' => $row['lost'],
                'goals_for' => $row['goals_for'],
                'goals_against' => $row['goals_against'],
                'points' => $row['points'],
                'form' => null,
            ]);
        }
    }

    private function shortName(string $name): string
    {
        $special = [
            'Manchester City' => 'Man City',
            'Manchester United' => 'Man United',
            'Tottenham Hotspur' => 'Tottenham',
            'Paris Saint-Germain' => 'PSG',
            'Borussia Dortmund' => 'Dortmund',
            'Bayer Leverkusen' => 'Leverkusen',
            'Atletico Madrid' => 'Atletico',
            'Athletic Club' => 'Athletic',
            'Rangers International' => 'Rangers',
            'Shooting Stars' => '3SC',
            'Real Sociedad' => 'Sociedad',
            'Eintracht Frankfurt' => 'Frankfurt',
        ];

        return $special[$name] ?? $name;
    }

    private function ensureDirectories(): void
    {
        File::ensureDirectoryExists(public_path('images/teams'));
        File::ensureDirectoryExists(public_path('images/leagues'));
        File::ensureDirectoryExists(public_path('images/bookmakers'));
    }

    private function writeTeamCrest(Team $team, int $index, string $leagueColor): void
    {
        $initials = collect(explode(' ', $team->name))
            ->filter()
            ->take(2)
            ->map(fn (string $word): string => mb_substr($word, 0, 1))
            ->implode('');

        $palette = ['#10B981', '#38BDF8', '#F59E0B', '#F43F5E', '#8B5CF6', '#22D3EE', '#84CC16', '#FB923C'];
        $accent = $palette[$index % count($palette)];
        $safe = e($initials);

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" role="img" aria-label="{$team->name} crest">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="{$leagueColor}"/>
      <stop offset="1" stop-color="{$accent}"/>
    </linearGradient>
  </defs>
  <path d="M32 4 56 12v20c0 14-10 23-24 28C18 55 8 46 8 32V12L32 4Z" fill="url(#g)" stroke="rgba(255,255,255,.55)" stroke-width="1.5"/>
  <circle cx="32" cy="29" r="15" fill="rgba(2,6,23,.38)"/>
  <text x="32" y="35" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="15" font-weight="700" fill="#fff">{$safe}</text>
</svg>
SVG;

        File::put(public_path('images/teams/'.$team->slug.'.svg'), $svg);
    }

    private function writeLeagueCrest(string $name, string $color): void
    {
        $initials = collect(explode(' ', $name))
            ->filter()
            ->take(3)
            ->map(fn (string $word): string => mb_substr($word, 0, 1))
            ->implode('');

        $safe = e($initials);

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" role="img" aria-label="{$name} logo">
  <defs>
    <linearGradient id="lg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="{$color}"/>
      <stop offset="1" stop-color="#0B1220"/>
    </linearGradient>
  </defs>
  <rect x="6" y="6" width="52" height="52" rx="16" fill="url(#lg)" stroke="rgba(255,255,255,.2)"/>
  <text x="32" y="39" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="17" font-weight="800" fill="#fff">{$safe}</text>
</svg>
SVG;

        File::put(public_path('images/leagues/'.Str::slug($name).'.svg'), $svg);
    }
}
