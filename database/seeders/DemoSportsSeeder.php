<?php

namespace Database\Seeders;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sample fixtures, calls and settled records for every non-football sport the
 * demo tabs show. Everything is marked is_demo and only appears when a sport
 * has no real provider feed, so it can be previewed safely alongside live
 * football data.
 */
class DemoSportsSeeder extends Seeder
{
    /**
     * @var array<string, array{
     *     league: string,
     *     short: string,
     *     country: string,
     *     teams: array<string, string>,
     *     results: array<int, array{0: int, 1: int}>
     * }>
     */
    private array $catalogue = [
        'basketball' => [
            'league' => 'NBA',
            'short' => 'NBA',
            'country' => 'USA',
            'teams' => [
                'Los Angeles Lakers' => 'LAL',
                'Boston Celtics' => 'BOS',
                'Golden State Warriors' => 'GSW',
                'Milwaukee Bucks' => 'MIL',
                'Denver Nuggets' => 'DEN',
                'Miami Heat' => 'MIA',
                'Phoenix Suns' => 'PHX',
                'New York Knicks' => 'NYK',
            ],
            'results' => [[112, 104], [98, 101]],
        ],
        'tennis' => [
            'league' => 'ATP Tour',
            'short' => 'ATP',
            'country' => 'International',
            'teams' => [
                'Jannik Sinner' => 'Sinner',
                'Carlos Alcaraz' => 'Alcaraz',
                'Novak Djokovic' => 'Djokovic',
                'Daniil Medvedev' => 'Medvedev',
                'Alexander Zverev' => 'Zverev',
                'Holger Rune' => 'Rune',
                'Casper Ruud' => 'Ruud',
                'Taylor Fritz' => 'Fritz',
            ],
            'results' => [[2, 1], [1, 2]],
        ],
        'table_tennis' => [
            'league' => 'Setka Cup',
            'short' => 'Setka',
            'country' => 'Ukraine',
            'teams' => [
                'Bohdan Chaikovskyi' => 'Chaikovskyi',
                'Viktor Slozka' => 'Slozka',
                'Josef Hanacek' => 'Hanacek',
                'Mikhail Taranko' => 'Taranko',
                'Oleksandr Osadchyi' => 'Osadchyi',
                'Stefan Yakimenko' => 'Yakimenko',
                'Viktor Hyriavyi' => 'Hyriavyi',
                'Volodymyr Khyzhnyak' => 'Khyzhnyak',
            ],
            'results' => [[3, 2], [1, 3]],
        ],
        'boxing' => [
            'league' => 'International Matchups',
            'short' => 'Boxing',
            'country' => 'International',
            'teams' => [
                'Chantelle Cameron' => 'Cameron',
                'Mikaela Mayer' => 'Mayer',
                'Alistair Overeem' => 'Overeem',
                'Errol Zimmerman' => 'Zimmerman',
                'Anahit Aroyan' => 'Aroyan',
                'Sharadene Fortuin' => 'Fortuin',
                'Nelvie Tiafack' => 'Tiafack',
                'Sergio Sarabia' => 'Sarabia',
            ],
            'results' => [[1, 0], [0, 1]],
        ],
        'darts' => [
            'league' => 'PDC World Championship',
            'short' => 'PDC',
            'country' => 'International',
            'teams' => [
                'Luke Littler' => 'Littler',
                'Luke Humphries' => 'Humphries',
                'Michael van Gerwen' => 'van Gerwen',
                'Gerwyn Price' => 'Price',
                'Michael Smith' => 'M Smith',
                'Rob Cross' => 'Cross',
                'Stephen Bunting' => 'Bunting',
                'Dave Chisnall' => 'Chisnall',
            ],
            'results' => [[3, 1], [2, 3]],
        ],
        'rugby' => [
            'league' => 'United Rugby Championship',
            'short' => 'URC',
            'country' => 'Europe',
            'teams' => [
                'Leinster' => 'LEI',
                'Munster' => 'MUN',
                'Glasgow Warriors' => 'GLA',
                'Edinburgh' => 'EDI',
                'Ulster' => 'ULS',
                'Connacht' => 'CON',
                'Scarlets' => 'SCA',
                'Ospreys' => 'OSP',
            ],
            'results' => [[27, 19], [17, 24]],
        ],
        'ice_hockey' => [
            'league' => 'NHL',
            'short' => 'NHL',
            'country' => 'USA',
            'teams' => [
                'Boston Bruins' => 'BOS',
                'Colorado Avalanche' => 'COL',
                'Edmonton Oilers' => 'EDM',
                'New York Rangers' => 'NYR',
                'Toronto Maple Leafs' => 'TOR',
                'Vegas Golden Knights' => 'VGK',
                'Tampa Bay Lightning' => 'TBL',
                'Dallas Stars' => 'DAL',
            ],
            'results' => [[4, 2], [2, 3]],
        ],
        'cricket' => [
            'league' => 'IPL',
            'short' => 'IPL',
            'country' => 'India',
            'teams' => [
                'Mumbai Indians' => 'MI',
                'Chennai Super Kings' => 'CSK',
                'Royal Challengers Bengaluru' => 'RCB',
                'Kolkata Knight Riders' => 'KKR',
                'Rajasthan Royals' => 'RR',
                'Sunrisers Hyderabad' => 'SRH',
                'Delhi Capitals' => 'DC',
                'Punjab Kings' => 'PBKS',
            ],
            'results' => [[186, 172], [164, 168]],
        ],
    ];

    public function run(): void
    {
        $market = PredictionMarket::query()->where('code', 'match_result')->first();

        if ($market === null) {
            $this->command?->warn('Prediction markets are not seeded; skipping sport demo fixtures.');

            return;
        }

        foreach ($this->catalogue as $sport => $meta) {
            $league = League::updateOrCreate(
                ['provider_id' => 'demo:'.$sport.':league'],
                [
                    'name' => $meta['league'],
                    'short_name' => $meta['short'],
                    'country' => $meta['country'],
                    'sport' => $sport,
                    'logo_url' => null,
                    'season' => (int) config('football.season', 2026),
                    'is_active' => true,
                    'priority' => 20,
                    'external_payload' => ['demo' => true, 'sport_demo' => $sport],
                ],
            );

            $teams = collect($meta['teams'])->map(fn (string $short, string $name): Team => Team::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'short_name' => $short,
                    'logo_url' => null,
                    'country' => $meta['country'],
                    'is_active' => true,
                    'external_payload' => ['demo' => true, 'sport_demo' => $sport],
                ],
            ))->values();

            $this->seedUpcoming($sport, $league, $teams, $market);
            $this->seedResults($sport, $league, $teams, $meta['results'], $market);
            $this->seedLive($sport, $league, $teams, $market);
        }
    }

    /**
     * @param  Collection<int, Team>  $teams
     */
    private function seedUpcoming(string $sport, League $league, Collection $teams, PredictionMarket $market): void
    {
        foreach ([[0, 1], [2, 3], [4, 5], [6, 7]] as $index => [$homeIndex, $awayIndex]) {
            $fixture = Fixture::updateOrCreate(
                ['provider_id' => 'demo:'.$sport.':upcoming:'.$index],
                [
                    'league_id' => $league->id,
                    'home_team_id' => $teams[$homeIndex]->id,
                    'away_team_id' => $teams[$awayIndex]->id,
                    'kickoff_at' => now()->addDays(3 + intdiv($index, 2))->setTime(17 + ($index % 3) * 2, 0),
                    'status' => FixtureStatus::Scheduled,
                    'venue' => $teams[$homeIndex]->name.' Arena',
                    'round' => 'Demo round '.($index + 1),
                    'season' => (int) config('football.season', 2026),
                    'sport' => $sport,
                    'is_featured' => $index === 0,
                    'last_synced_at' => now(),
                    'is_demo' => true,
                    'external_payload' => ['demo' => true, 'sport_demo' => $sport],
                ],
            );

            $probability = 54 + ($index % 3) * 5;
            $this->seedPrediction($fixture, $teams[$homeIndex], $teams[$awayIndex], $market, $probability);
        }
    }

    /**
     * @param  Collection<int, Team>  $teams
     * @param  array<int, array{0: int, 1: int}>  $results
     */
    private function seedResults(string $sport, League $league, Collection $teams, array $results, PredictionMarket $market): void
    {
        foreach ($results as $index => [$homeScore, $awayScore]) {
            $home = $teams[$index * 2];
            $away = $teams[$index * 2 + 1];
            $kickoff = now()->subDays(2 + $index)->setTime(18, 0);

            $fixture = Fixture::updateOrCreate(
                ['provider_id' => 'demo:'.$sport.':result:'.$index],
                [
                    'league_id' => $league->id,
                    'home_team_id' => $home->id,
                    'away_team_id' => $away->id,
                    'kickoff_at' => $kickoff,
                    'status' => FixtureStatus::Finished,
                    'home_score' => $homeScore,
                    'away_score' => $awayScore,
                    'ht_home_score' => intdiv($homeScore, 2),
                    'ht_away_score' => intdiv($awayScore, 2),
                    'venue' => $home->name.' Arena',
                    'round' => 'Demo round '.(5 + $index),
                    'season' => (int) config('football.season', 2026),
                    'sport' => $sport,
                    'last_synced_at' => now(),
                    'is_demo' => true,
                    'external_payload' => ['demo' => true, 'sport_demo' => $sport],
                ],
            );

            $prediction = $this->seedPrediction($fixture, $home, $away, $market, 58 + $index * 4);
            $homeWon = $homeScore > $awayScore;
            $actual = $homeWon ? $home->short_name.' win' : $away->short_name.' win';
            $status = $homeWon ? 'won' : 'lost';

            PredictionResult::updateOrCreate(
                ['prediction_id' => $prediction->id],
                [
                    'status' => $status,
                    'actual_outcome' => $actual,
                    'home_score' => $homeScore,
                    'away_score' => $awayScore,
                    'ht_home_score' => intdiv($homeScore, 2),
                    'ht_away_score' => intdiv($awayScore, 2),
                    'resolved_at' => $kickoff->copy()->addHours(2),
                ],
            );

            PredictionHistory::updateOrCreate(
                ['fixture_id' => $fixture->id, 'is_backtest' => false],
                [
                    'prediction_id' => $prediction->id,
                    'league_id' => $league->id,
                    'sport' => $sport,
                    'fixture_label' => $home->name.' vs '.$away->name,
                    'league_name' => $league->name,
                    'market_name' => $market->name,
                    'market_category' => $market->category,
                    'outcome_label' => $prediction->outcome_label,
                    'probability' => $prediction->probability,
                    'confidence' => $prediction->confidence->value,
                    'status' => $status,
                    'is_primary' => true,
                    'kickoff_at' => $kickoff,
                    'settled_at' => $kickoff->copy()->addHours(2),
                    'snapshot' => [
                        'market_code' => $market->code,
                        'actual_outcome' => $actual,
                        'score' => ['home' => $homeScore, 'away' => $awayScore],
                        'demo' => true,
                        'sport_demo' => $sport,
                    ],
                ],
            );
        }
    }

    /**
     * @param  Collection<int, Team>  $teams
     */
    private function seedLive(string $sport, League $league, Collection $teams, PredictionMarket $market): void
    {
        $home = $teams[0];
        $away = $teams[1];

        $fixture = Fixture::updateOrCreate(
            ['provider_id' => 'demo:'.$sport.':live:0'],
            [
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => now()->subMinutes(28),
                'status' => FixtureStatus::Live,
                'minute' => 28,
                'home_score' => in_array($sport, ['tennis'], true) ? 1 : 2,
                'away_score' => 1,
                'venue' => $home->name.' Arena',
                'round' => 'Demo round live',
                'season' => (int) config('football.season', 2026),
                'sport' => $sport,
                'last_synced_at' => now(),
                'is_demo' => true,
                'external_payload' => ['demo' => true, 'sport_demo' => $sport],
            ],
        );

        $this->seedPrediction($fixture, $home, $away, $market, 61);
    }

    private function seedPrediction(Fixture $fixture, Team $home, Team $away, PredictionMarket $market, int $homeProbability): Prediction
    {
        $homeProbability = max(35, min(75, $homeProbability));
        $awayProbability = 100 - $homeProbability;
        $homeFavorite = $homeProbability >= $awayProbability;

        foreach ([
            ['code' => 'home', 'label' => $home->short_name.' win', 'probability' => $homeProbability, 'confidence' => PredictionConfidence::High],
            ['code' => 'away', 'label' => $away->short_name.' win', 'probability' => $awayProbability, 'confidence' => PredictionConfidence::Medium],
        ] as $outcome) {
            Prediction::updateOrCreate(
                [
                    'fixture_id' => $fixture->id,
                    'prediction_market_id' => $market->id,
                    'outcome_code' => $outcome['code'],
                ],
                [
                    'model_version' => 'demo-sport-1.0',
                    'outcome_label' => $outcome['label'],
                    'probability' => $outcome['probability'],
                    'confidence' => $outcome['confidence'],
                    'data_quality' => 0.82,
                    'explanation' => 'Demo sample output for the '.$fixture->sport.' preview.',
                    'odds' => round(100 / $outcome['probability'] * 1.05, 2),
                    'is_recommended' => $homeFavorite
                        ? $outcome['code'] === 'home'
                        : $outcome['code'] === 'away',
                    'is_experimental' => true,
                    'generated_at' => now(),
                ],
            );
        }

        return Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('prediction_market_id', $market->id)
            ->where('is_recommended', true)
            ->firstOrFail();
    }
}
