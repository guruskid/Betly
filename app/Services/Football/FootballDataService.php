<?php

namespace App\Services\Football;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\MatchStatistic;
use App\Models\Team;
use App\Models\TeamForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class FootballDataService
{
    private readonly TeamNameResolver $teams;

    public function __construct(
        private readonly FootballProvider $provider,
        ?TeamNameResolver $teams = null,
    ) {
        $this->teams = $teams ?? new TeamNameResolver;
    }

    public function provider(): FootballProvider
    {
        return $this->provider;
    }

    public function isConfigured(): bool
    {
        return $this->provider->isConfigured();
    }

    public function mode(): string
    {
        return $this->isConfigured() ? 'live' : 'demo';
    }

    /**
     * @return array{fixtures: int, updated: int}
     */
    public function syncFixtures(int $daysBack = 1, int $daysForward = 7): array
    {
        if (! $this->isConfigured()) {
            return ['fixtures' => 0, 'updated' => 0];
        }

        $created = 0;
        $updated = 0;
        $today = Carbon::today();

        for ($offset = -$daysBack; $offset <= $daysForward; $offset++) {
            $date = $today->copy()->addDays($offset)->toDateString();

            foreach ($this->provider->fixturesByDate($date) as $row) {
                try {
                    $fixture = $this->persistFixture($row);
                    $fixture->wasRecentlyCreated ? $created++ : $updated++;
                } catch (Throwable $exception) {
                    Log::warning('Unable to persist football fixture', [
                        'provider_id' => $row['provider_id'] ?? null,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }

        return ['fixtures' => $created, 'updated' => $updated];
    }

    /**
     * @return array{fixtures: int, updated: int}
     */
    public function syncLiveFixtures(): array
    {
        if (! $this->isConfigured()) {
            return ['fixtures' => 0, 'updated' => 0];
        }

        $created = 0;
        $updated = 0;

        foreach ($this->provider->liveFixtures() as $row) {
            try {
                $fixture = $this->persistFixture($row);
                $fixture->wasRecentlyCreated ? $created++ : $updated++;
            } catch (Throwable $exception) {
                Log::warning('Unable to persist live fixture', [
                    'provider_id' => $row['provider_id'] ?? null,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return ['fixtures' => $created, 'updated' => $updated];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function persistFixture(array $row): Fixture
    {
        $providerId = (string) ($row['provider_id'] ?? '');

        if ($providerId === '') {
            throw new \InvalidArgumentException('Fixture is missing a provider id.');
        }

        return DB::transaction(function () use ($row, $providerId): Fixture {
            $leagueData = $row['league'];
            $league = $this->persistLeague($leagueData);

            $homeTeam = $this->persistTeam($row['home'], $leagueData['country']);
            $awayTeam = $this->persistTeam($row['away'], $leagueData['country']);

            $status = $this->mapStatus((string) $row['status_short']);
            $kickoff = $row['kickoff_at'] ? Carbon::parse($row['kickoff_at'])->setTimezone(config('app.timezone')) : now();

            $fixture = $this->findFixture($providerId, $homeTeam->id, $awayTeam->id, $kickoff)
                ?? new Fixture(['provider_id' => $providerId]);

            $fixture->fill([
                'provider_id' => $providerId,
                'league_id' => $league->id,
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'kickoff_at' => $kickoff,
                'status' => $status,
                'minute' => $row['minute'] ?? null,
                'home_score' => $row['goals']['home'] ?? $fixture->home_score,
                'away_score' => $row['goals']['away'] ?? $fixture->away_score,
                'ht_home_score' => $row['half_time']['home'] ?? $fixture->ht_home_score,
                'ht_away_score' => $row['half_time']['away'] ?? $fixture->ht_away_score,
                'venue' => ($row['venue'] ?? null) ?: $fixture->venue,
                'round' => $leagueData['round'] ?? $fixture->round,
                'season' => $leagueData['season'] ?? $fixture->season ?? config('football.season'),
                'is_featured' => $league->priority <= 4,
                'is_demo' => false,
                'last_synced_at' => now(),
                // A provider sync must not wipe enrichment added elsewhere
                // (Bet9ja odds, lineup snapshots, stats markers, injuries).
                'external_payload' => array_merge(
                    is_array($fixture->external_payload) ? $fixture->external_payload : [],
                    is_array($row['raw'] ?? null) ? $row['raw'] : [],
                ),
            ])->save();

            if ($status === FixtureStatus::Finished && $fixture->home_score !== null && $fixture->away_score !== null) {
                $this->recordTeamForm($fixture);
            }

            return $fixture;
        });
    }

    private function findFixture(string $providerId, int $homeTeamId, int $awayTeamId, Carbon $kickoff): ?Fixture
    {
        $fixture = Fixture::query()->where('provider_id', $providerId)->first();

        if ($fixture) {
            return $fixture;
        }

        if (! in_array($this->provider->name(), ['thesportsdb', 'sportapi'], true)) {
            return null;
        }

        // Imported datasets use provider-specific IDs. Match the same meeting
        // by teams and kickoff window so switching providers does not create
        // duplicate fixtures for an already imported match.
        return Fixture::query()
            ->where('home_team_id', $homeTeamId)
            ->where('away_team_id', $awayTeamId)
            ->whereBetween('kickoff_at', [
                $kickoff->copy()->subHours(6),
                $kickoff->copy()->addHours(6),
            ])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistLeague(array $data): League
    {
        $usesNames = in_array($this->provider->name(), ['thesportsdb', 'sportapi'], true);
        $priority = $this->leaguePriority((string) ($data['provider_id'] ?? ''));

        $league = $usesNames
            ? $this->findLeagueByName((string) $data['name'])
            : League::query()->where('provider_id', $data['provider_id'] ?? null)->first();

        if (! $league) {
            $league = new League(['provider_id' => $data['provider_id'] ?? null]);
        }

        $league->fill([
            'name' => $usesNames && $league->exists ? $league->name : $data['name'],
            'country' => ($data['country'] ?? null) ?: $league->country,
            'logo_url' => ($data['logo'] ?? null) ?: $league->logo_url,
            'season' => $data['season'] ?? $league->season ?? config('football.season'),
            'is_active' => true,
            'priority' => $priority,
        ])->save();

        return $league;
    }

    private function findLeagueByName(string $name): ?League
    {
        foreach ($this->leagueNameCandidates($name) as $candidate) {
            $league = League::query()->where('name', $candidate)->first();

            if ($league) {
                return $league;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function leagueNameCandidates(string $name): array
    {
        $aliases = [
            'english premier league' => 'premier league',
            'english league championship' => 'efl championship',
            'english league 1' => 'efl league one',
            'english league 2' => 'efl league two',
            'spanish la liga' => 'la liga',
            'italian serie a' => 'serie a',
            'german bundesliga' => 'bundesliga',
            'french ligue 1' => 'ligue 1',
        ];

        $candidates = [$name];
        $key = mb_strtolower(trim($name));

        if (isset($aliases[$key])) {
            $candidates[] = $aliases[$key];
        }

        $stripped = preg_replace(
            '/^(English|Spanish|Italian|German|French|Dutch|Portuguese|Turkish|Belgian|Greek|Austrian|Danish|Norwegian|Swedish|Russian|Mexican|American|Brazilian|Argentine|Chilean|Colombian|Peruvian|Uruguayan|Ecuadorian|Paraguayan|Japanese|Chinese|Australian|Saudi|South African|Indian|European|Scottish|Welsh|Irish)\s+/i',
            '',
            $name,
        );

        if (is_string($stripped) && $stripped !== '' && $stripped !== $name) {
            $candidates[] = $stripped;
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @param  array{provider_id: string, name: string, logo: ?string}  $data
     */
    private function persistTeam(array $data, ?string $country): Team
    {
        if (in_array($this->provider->name(), ['thesportsdb', 'sportapi'], true)) {
            return $this->teams->resolve($data['name'], $country, $data['logo'] ?? null);
        }

        $providerId = (string) ($data['provider_id'] ?? '');

        if ($providerId === '') {
            throw new \InvalidArgumentException('Team is missing a provider id.');
        }

        $team = Team::firstOrCreate(
            ['provider_id' => $providerId],
            [
                'name' => $data['name'],
                'short_name' => Str::limit($data['name'], 30, ''),
                'slug' => Str::slug($data['name']).'-'.$providerId,
                'country' => $country,
                'is_active' => true,
            ],
        );

        $team->fill([
            'name' => $data['name'],
            'logo_url' => $data['logo'] ?: $team->logo_url,
            'country' => $country ?? $team->country,
        ])->save();

        return $team;
    }

    private function leaguePriority(string $providerId): int
    {
        $priorities = config('football.priority_leagues.'.config('football.provider'), []);
        $priorities = is_array($priorities)
            ? array_map(fn (mixed $value): string => (string) $value, $priorities)
            : [];
        $priority = array_search($providerId, $priorities, true);

        return $priority === false ? 10 : (int) $priority + 1;
    }

    public function mapStatus(string $short): FixtureStatus
    {
        return match ($short) {
            '1H', '2H', 'ET', 'BT', 'P', 'LIVE', 'SUSP', 'INT' => FixtureStatus::Live,
            'HT' => FixtureStatus::Halftime,
            'FT', 'AET', 'PEN' => FixtureStatus::Finished,
            'PST', 'TBD' => FixtureStatus::Postponed,
            'CANC', 'ABD', 'AWD', 'WO' => FixtureStatus::Cancelled,
            default => FixtureStatus::Scheduled,
        };
    }

    public function recordTeamForm(Fixture $fixture): void
    {
        $rows = [
            [$fixture->homeTeam, true, (int) $fixture->home_score, (int) $fixture->away_score, $fixture->away_team_id],
            [$fixture->awayTeam, false, (int) $fixture->away_score, (int) $fixture->home_score, $fixture->home_team_id],
        ];

        foreach ($rows as [$team, $isHome, $goalsFor, $goalsAgainst, $opponentId]) {
            $result = $goalsFor > $goalsAgainst ? 'W' : ($goalsFor === $goalsAgainst ? 'D' : 'L');

            TeamForm::updateOrCreate(
                ['team_id' => $team->id, 'fixture_id' => $fixture->id],
                [
                    'league_id' => $fixture->league_id,
                    'opponent_id' => $opponentId,
                    'played_at' => $fixture->kickoff_at,
                    'is_home' => $isHome,
                    'result' => $result,
                    'goals_for' => $goalsFor,
                    'goals_against' => $goalsAgainst,
                    'points' => $result === 'W' ? 3 : ($result === 'D' ? 1 : 0),
                ],
            );
        }
    }

    /**
     * Enrich a fixture with API statistics, injuries and consensus odds.
     */
    public function syncFixtureDetails(Fixture $fixture): void
    {
        if (! $this->isConfigured() || ! $fixture->provider_id || ! ctype_digit((string) $fixture->provider_id)) {
            return;
        }

        try {
            $statistics = $this->provider->fixtureStatistics((int) $fixture->provider_id);

            if ($statistics) {
                $this->persistStatistics($fixture, $statistics);
            }

            $injuries = $this->provider->injuries((int) $fixture->provider_id);
            $odds = $this->provider->odds((int) $fixture->provider_id);

            $payload = $fixture->external_payload ?? [];
            if ($injuries !== []) {
                $payload['injuries'] = $injuries;
            }
            if ($odds) {
                $payload['consensus_odds'] = $this->parseConsensusOdds($odds);
            }
            $fixture->update(['external_payload' => $payload]);
        } catch (Throwable $exception) {
            Log::warning('Fixture detail sync failed', ['fixture_id' => $fixture->id, 'error' => $exception->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persistStatistics(Fixture $fixture, array $payload): void
    {
        if (is_array($payload['eventstats'] ?? null)) {
            $this->persistEventStatistics($fixture, $payload['eventstats']);

            return;
        }

        $rows = $payload['response'] ?? [];
        if (! is_array($rows)) {
            return;
        }

        $teams = [$fixture->homeTeam, $fixture->awayTeam];

        foreach ($rows as $row) {
            $providerTeamId = (string) ($row['team']['id'] ?? '');
            $team = collect($teams)->first(fn (Team $candidate): bool => (string) $candidate->provider_id === $providerTeamId);

            if (! $team) {
                continue;
            }

            $metrics = collect($row['statistics'] ?? [])->mapWithKeys(function (array $item): array {
                $value = $item['value'] ?? null;

                return [Str::slug((string) ($item['type'] ?? ''), '_') => $value];
            });

            MatchStatistic::updateOrCreate(
                ['fixture_id' => $fixture->id, 'team_id' => $team->id],
                [
                    'is_home' => $fixture->home_team_id === $team->id,
                    'possession' => $this->numeric($metrics->get('ball_possession')),
                    'shots' => $this->numeric($metrics->get('total_shots')),
                    'shots_on_target' => $this->numeric($metrics->get('shots_on_goal')),
                    'shots_off_target' => $this->numeric($metrics->get('shots_off_goal')),
                    'corners' => $this->numeric($metrics->get('corner_kicks')),
                    'yellow_cards' => $this->numeric($metrics->get('yellow_cards')),
                    'red_cards' => $this->numeric($metrics->get('red_cards')),
                    'fouls' => $this->numeric($metrics->get('fouls')),
                    'offsides' => $this->numeric($metrics->get('offsides')),
                    'xg' => $this->decimal($metrics->get('expected_goals')),
                    'passes' => $this->numeric($metrics->get('total_passes')),
                    'pass_accuracy' => $this->decimal($metrics->get('passes_accurate')),
                ],
            );
        }
    }

    /**
     * TheSportsDB returns match-level statistics with a home and away value.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function persistEventStatistics(Fixture $fixture, array $rows): void
    {
        $metrics = collect($rows)->mapWithKeys(function (array $row): array {
            $key = Str::slug((string) ($row['strStat'] ?? ''), '_');

            return $key === '' ? [] : [$key => [
                'home' => $row['intHome'] ?? null,
                'away' => $row['intAway'] ?? null,
            ]];
        });

        $sides = [
            [$fixture->homeTeam, true, 'home'],
            [$fixture->awayTeam, false, 'away'],
        ];

        foreach ($sides as [$team, $isHome, $side]) {
            if (! $team) {
                continue;
            }

            $value = function (string $key) use ($metrics, $side): mixed {
                $stat = $metrics->get($key);

                return is_array($stat) ? ($stat[$side] ?? null) : null;
            };

            MatchStatistic::updateOrCreate(
                ['fixture_id' => $fixture->id, 'team_id' => $team->id],
                [
                    'is_home' => $isHome,
                    'possession' => $this->numeric($value('ball_possession')),
                    'shots' => $this->numeric($value('total_shots')),
                    'shots_on_target' => $this->numeric($value('shots_on_goal')),
                    'shots_off_target' => $this->numeric($value('shots_off_goal')),
                    'corners' => $this->numeric($value('corner_kicks')),
                    'yellow_cards' => $this->numeric($value('yellow_cards')),
                    'red_cards' => $this->numeric($value('red_cards')),
                    'fouls' => $this->numeric($value('fouls')),
                    'offsides' => $this->numeric($value('offsides')),
                    'xg' => $this->decimal($value('expected_goals')),
                    'passes' => $this->numeric($value('total_passes')),
                    'pass_accuracy' => $this->decimal($value('passes_accurate')),
                ],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, float>|null
     */
    private function parseConsensusOdds(array $payload): ?array
    {
        $rows = $payload['response'] ?? [];
        if (! is_array($rows) || $rows === []) {
            return null;
        }

        $bookmakers = $rows[0]['bookmakers'] ?? [];
        $home = $draw = $away = $over25 = [];
        $count = 0;

        foreach ($bookmakers as $bookmaker) {
            if ($count >= 4) {
                break;
            }

            foreach ($bookmaker['bets'] ?? [] as $bet) {
                $betName = (string) ($bet['name'] ?? '');

                if ($betName === 'Goals Over/Under') {
                    $overValue = collect($bet['values'] ?? [])->first(
                        fn (array $value): bool => strtolower((string) ($value['value'] ?? '')) === 'over 2.5',
                    );
                    $odd = is_numeric($overValue['odd'] ?? null) ? (float) $overValue['odd'] : null;
                    if ($odd !== null) {
                        $over25[] = $odd;
                    }

                    continue;
                }

                if ($betName !== 'Match Winner') {
                    continue;
                }

                foreach ($bet['values'] ?? [] as $value) {
                    $odd = is_numeric($value['odd'] ?? null) ? (float) $value['odd'] : null;
                    if ($odd === null) {
                        continue;
                    }
                    match (strtolower((string) ($value['value'] ?? ''))) {
                        'home' => $home[] = $odd,
                        'draw' => $draw[] = $odd,
                        'away' => $away[] = $odd,
                        default => null,
                    };
                }
                $count++;
            }
        }

        if ($home === [] || $draw === [] || $away === []) {
            return null;
        }

        return [
            'home' => round(array_sum($home) / count($home), 2),
            'draw' => round(array_sum($draw) / count($draw), 2),
            'away' => round(array_sum($away) / count($away), 2),
            'over_2_5' => $over25 !== [] ? round(array_sum($over25) / count($over25), 2) : null,
        ];
    }

    private function numeric(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            $value = is_string($value) ? rtrim(trim($value), '%') : $value;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function decimal(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            $value = is_string($value) ? rtrim(trim($value), '%') : $value;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
