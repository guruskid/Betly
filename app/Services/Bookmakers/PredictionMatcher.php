<?php

namespace App\Services\Bookmakers;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Services\Football\TeamNameKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PredictionMatcher
{
    private const MATCH_ALIAS = 1;

    private const MATCH_SUBSTRING = 2;

    private const MATCH_EXACT = 3;

    /**
     * Common bookmaker short names → our full team names.
     *
     * @var array<string, string>
     */
    private array $teamAliases = [
        'man city' => 'manchester city',
        'man utd' => 'manchester united',
        'man united' => 'manchester united',
        'newcastle' => 'newcastle united',
        'newcastle utd' => 'newcastle united',
        'tottenham' => 'tottenham hotspur',
        'spurs' => 'tottenham hotspur',
        'nottingham forest' => 'nottingham forest',
        'nott m forest' => 'nottingham forest',
        'west ham' => 'west ham united',
        'brighton' => 'brighton hove albion',
        'ath bilbao' => 'athletic club',
        'ath madrid' => 'atletico madrid',
        'club atletico de madrid' => 'atletico madrid',
        'atletico de madrid' => 'atletico madrid',
        'sociedad' => 'real sociedad',
        'real sociedad de futbol' => 'real sociedad',
        'betis' => 'real betis',
        'real betis balompie' => 'real betis',
        'fc barcelona' => 'barcelona',
        'barca' => 'barcelona',
        'ca osasuna' => 'osasuna',
        'dortmund' => 'borussia dortmund',
        'leverkusen' => 'bayer leverkusen',
        'bayer 04 leverkusen' => 'bayer leverkusen',
        'leipzig' => 'rb leipzig',
        'frankfurt' => 'eintracht frankfurt',
        'ein frankfurt' => 'eintracht frankfurt',
        'm gladbach' => 'borussia monchengladbach',
        'west brom' => 'west bromwich albion',
        'sheffield utd' => 'sheffield united',
        'sheffield wed' => 'sheffield wednesday',
        'qpr' => 'queens park rangers',
        'stoke' => 'stoke city',
        'swansea' => 'swansea city',
        'hull' => 'hull city',
        'leicester' => 'leicester city',
        'leeds' => 'leeds united',
        'inter' => 'inter milan',
        'fc internazionale milano' => 'inter milan',
        'milan' => 'ac milan',
        'ssc napoli' => 'napoli',
        'as roma' => 'roma',
        'ss lazio' => 'lazio',
        'atalanta bc' => 'atalanta',
        'acf fiorentina' => 'fiorentina',
        'juve' => 'juventus',
        'bayern' => 'bayern munich',
        'fc bayern munchen' => 'bayern munich',
        'bayern munchen' => 'bayern munich',
        'vfb stuttgart' => 'stuttgart',
        'vfl wolfsburg' => 'wolfsburg',
        'psg' => 'paris saint germain',
        'paris sg' => 'paris saint germain',
        'olympique de marseille' => 'marseille',
        'as monaco' => 'monaco',
        'losc lille' => 'lille',
        'olympique lyonnais' => 'lyon',
        'ogc nice' => 'nice',
        'rc lens' => 'lens',
        'stade rennais' => 'rennes',
        'stade rennais 1901' => 'rennes',
        'afc ajax' => 'ajax',
        'ajax amsterdam' => 'ajax',
        'psv eindhoven' => 'psv',
        'feyenoord rotterdam' => 'feyenoord',
        'sl benfica' => 'benfica',
        'fc porto' => 'porto',
        'sporting cp' => 'sporting',
        'rb salzburg' => 'salzburg',
        'fc ararat armenia' => 'ararat armenia',
        'fk borac banja luka' => 'borac banja luka',
        'st truidense vv' => 'sint truidense',
        'st truidense' => 'sint truidense',
        'f c kobenhavn' => 'copenhagen',
        'fc kobenhavn' => 'copenhagen',
        'sabah masazir' => 'sabah',
        'sabah fk' => 'sabah',
        'slavia prague' => 'sk slavia praha',
        'aek athens' => 'pae aek',
        'galatasaray istanbul' => 'galatasaray sk',
        'hearts' => 'heart of midlothian',
        'dundee utd' => 'dundee united',
        'st johnstone' => 'st johnstone',
        'inverness ct' => 'inverness caledonian thistle',
        'hamilton' => 'hamilton academical',
        'fc twente' => 'twente',
        'fc twente enschede' => 'twente',
        'scu torreense' => 'torreense',
        'agf aarhus' => 'agf',
        'stade rennais fc' => 'rennes',
        'mitteldeutscher' => 'syntainics mbc',
        'fc dinamo city' => 'dinamo tirana',
        'dinamo city' => 'dinamo tirana',
        'kf tirana' => 'tirana',
        'zed fc' => 'masr',
        'zed' => 'masr',
        'al ittihad alexandria club' => 'al ittihad',
        'al ittihad alexandria' => 'al ittihad',
        'modern sport fc' => 'future',
        'modern sport' => 'future',
        'royal charleroi sc' => 'sporting charleroi',
        'royal charleroi' => 'sporting charleroi',
        'charleroi' => 'sporting charleroi',
        'cologne' => '1 fc koln',
        'bodoe glimt' => 'bodo glimt',
        'bodoe/glimt' => 'bodo/glimt',
        'borneo samarinda' => 'pusamania borneo',
        'js omrane' => 'jeunesse sportive omrane',
        'nrb teleghma' => 'teleghma',
        'nrb nezla' => 'irb nezla',
        'kahrabaa ismailia' => 'kahraba ismailia',
        'karbalaa' => 'karbala',
        'maccabi achi nazareth' => 'maccabi ahi nazareth',
        'hapoel acre fc' => 'hapoel acre',
        'sabail' => 'sebail',
        'sabail fk' => 'sebail',
        'baniyas' => 'bani yas',
        'al wasl' => 'al wasl',
        'ajman' => 'ajman',
        'baku' => 'baku sportinq',
        'baku sc' => 'baku sportinq',
        'baku sportinq' => 'baku sportinq',
        'cabrayil' => 'cebrayil',
        'rahmatganj' => 'rahmatgonj',
        'rahmatganj mfs' => 'rahmatgonj mfs',
        'muang thong united' => 'muangthong united',
        'llanelli town' => 'llanelli',
    ];

    /**
     * Match a normalized selection to a model prediction.
     *
     * Candidate fixtures are narrowed by team name before loading predictions,
     * so the analyzer stays fast and memory-safe with thousands of fixtures.
     *
     * @param  array<string, mixed>  $selection
     */
    public function match(array $selection): ?Prediction
    {
        $direct = $this->matchOrientation($selection, false);

        if ($direct !== null) {
            return $direct;
        }

        $home = (string) ($selection['home'] ?? '');
        $away = (string) ($selection['away'] ?? '');

        if ($home === '' || $away === '') {
            return null;
        }

        return $this->matchOrientation($selection, true);
    }

    /**
     * @param  array<string, mixed>  $selection
     */
    private function matchOrientation(array $selection, bool $reversed): ?Prediction
    {
        $selectionHome = (string) ($selection['home'] ?? '');
        $selectionAway = (string) ($selection['away'] ?? '');
        $queryHome = $reversed ? $selectionAway : $selectionHome;
        $queryAway = $reversed ? $selectionHome : $selectionAway;
        $orientedSelection = $reversed ? $this->selectionForReversedFixture($selection) : $selection;

        $best = null;
        $bestScore = 0;

        foreach ($this->candidateFixtures($queryHome, $queryAway, $reversed) as $fixture) {
            $score = min(
                $this->teamMatchScore($fixture->homeTeam->name, $queryHome),
                $this->teamMatchScore($fixture->awayTeam->name, $queryAway),
            );

            if ($score === 0) {
                continue;
            }

            // Prefer the fixture whose clubs match the slip exactly. A fuzzy
            // match can otherwise pick "Dundee United" for a slip that says
            // "Dundee", and the wrong probability would look authoritative.
            if ($score <= $bestScore) {
                continue;
            }

            $prediction = $this->matchingPrediction($fixture, $orientedSelection);

            if ($prediction === null) {
                continue;
            }

            $best = $prediction;
            $bestScore = $score;

            if ($score === self::MATCH_EXACT) {
                break;
            }
        }

        return $best;
    }

    /**
     * Neutral-venue sports can list the same pairing in either player order.
     *
     * @param  array<string, mixed>  $selection
     * @return array<string, mixed>
     */
    private function selectionForReversedFixture(array $selection): array
    {
        $marketCode = (string) ($selection['market_code'] ?? '');
        $outcomeCode = (string) ($selection['outcome_code'] ?? '');

        $marketFlips = [
            'home_team_goals' => 'away_team_goals',
            'away_team_goals' => 'home_team_goals',
            'home_multigoals' => 'away_multigoals',
            'away_multigoals' => 'home_multigoals',
            'home_lead_by_one' => 'away_lead_by_one',
            'away_lead_by_one' => 'home_lead_by_one',
            'home_win_either_half' => 'away_win_either_half',
            'away_win_either_half' => 'home_win_either_half',
            'home_win_to_nil' => 'away_win_to_nil',
            'away_win_to_nil' => 'home_win_to_nil',
            'excluded_goals_home' => 'excluded_goals_away',
            'excluded_goals_away' => 'excluded_goals_home',
        ];

        if (isset($marketFlips[$marketCode])) {
            $selection['market_code'] = $marketFlips[$marketCode];

            return $selection;
        }

        $outcomeFlips = [
            'match_result' => ['home' => 'away', 'away' => 'home'],
            'draw_no_bet' => ['home' => 'away', 'away' => 'home', 'home_dnb' => 'away_dnb', 'away_dnb' => 'home_dnb'],
            'double_chance' => ['home_or_draw' => 'away_or_draw', 'away_or_draw' => 'home_or_draw'],
            'double_chance_1up' => ['home_or_draw' => 'draw_or_away', 'draw_or_away' => 'home_or_draw'],
            'point_spread' => ['home' => 'away', 'away' => 'home'],
            'handicap' => ['home' => 'away', 'away' => 'home'],
        ];

        if (isset($outcomeFlips[$marketCode][$outcomeCode])) {
            $selection['outcome_code'] = $outcomeFlips[$marketCode][$outcomeCode];

            if (in_array($marketCode, ['point_spread', 'handicap'], true) && isset($selection['line']) && is_numeric($selection['line'])) {
                $selection['line'] = -1.0 * (float) $selection['line'];
            }
        }

        return $selection;
    }

    /**
     * @param  array<string, mixed>  $selection
     */
    private function matchingPrediction(Fixture $fixture, array $selection): ?Prediction
    {
        $marketCode = $selection['market_code'] ?? null;
        $outcomeCode = $selection['outcome_code'] ?? null;
        $fixtureSport = strtolower((string) ($fixture->sport ?: $fixture->league?->sport ?: ''));

        // Boxing round totals arrive from bookmakers as plain "Over/Under"
        // lines, which the generic parser maps to football over/under codes.
        // Route those lines to the boxing total-rounds market on boxing fixtures.
        if ($fixtureSport === 'boxing' && is_string($marketCode) && str_starts_with($marketCode, 'over_under_')) {
            $outcomeText = strtolower((string) ($selection['outcome'] ?? ''));
            $outcomeCode = str_contains((string) $outcomeCode, 'under') || str_contains($outcomeText, 'under')
                ? 'under'
                : 'over';
            $selection['market_code'] = 'total_rounds';
            $selection['outcome_code'] = $outcomeCode;
            $marketCode = 'total_rounds';
        }

        if ($marketCode === null && $this->isSpecialUnmodelledMarket((string) ($selection['market'] ?? ''))) {
            return null;
        }

        $prediction = $fixture->predictions->first(function (Prediction $prediction) use ($selection, $marketCode, $outcomeCode): bool {
            if ($marketCode !== null && $prediction->market->code !== $marketCode) {
                return false;
            }

            if ($outcomeCode !== null && $prediction->outcome_code !== $outcomeCode) {
                return false;
            }

            if ($marketCode === null && ! $this->marketMatches(
                $prediction->market->name,
                $prediction->market->code,
                (string) ($selection['market'] ?? ''),
            )) {
                return false;
            }

            if ($outcomeCode === null && ! $this->textMatches(
                $prediction->outcome_label,
                (string) ($selection['outcome'] ?? ''),
            )) {
                return false;
            }

            return true;
        });

        if (! $prediction) {
            return null;
        }

        return $this->withSelectedLine($prediction, $selection);
    }

    /**
     * Score the exact handicap/total line on the slip from the stored model
     * distribution when it differs from the headline prediction line.
     *
     * @param  array<string, mixed>  $selection
     */
    private function withSelectedLine(Prediction $prediction, array $selection): ?Prediction
    {
        $marketCode = (string) $prediction->market?->code;

        if (! in_array($marketCode, ['point_spread', 'game_handicap', 'handicap', 'total_points', 'team_points', 'total_free_throws', 'ht_total_points', 'first_game_total_points', 'home_team_goals', 'away_team_goals', 'total_games', 'total_sets', 'total_rounds', 'total_runs', 'team_runs'], true)) {
            return $prediction;
        }

        $selectedLine = isset($selection['line']) && is_numeric($selection['line'])
            ? (float) $selection['line']
            : $this->lineFromOutcomeText((string) ($selection['outcome'] ?? ''));

        if ($selectedLine === null) {
            return $prediction;
        }

        if ($prediction->line !== null && abs((float) $prediction->line - $selectedLine) < 0.001) {
            return $prediction;
        }

        $predicted = $prediction->predicted_value;
        $residual = $prediction->residual_std;

        if ($predicted === null || $residual === null || (float) $residual <= 0) {
            return null;
        }

        $z = ($selectedLine - (float) $predicted) / ((float) $residual * sqrt(2.0));
        $threshold = 0.5 * $this->erfc($z);
        $code = (string) $prediction->outcome_code;

        $probability = match (true) {
            in_array($marketCode, ['point_spread', 'game_handicap', 'handicap'], true) && $code === 'home' => $threshold,
            in_array($marketCode, ['point_spread', 'game_handicap', 'handicap'], true) && $code === 'away' => 1.0 - $threshold,
            in_array($marketCode, ['total_points', 'team_points', 'total_free_throws', 'ht_total_points', 'first_game_total_points', 'home_team_goals', 'away_team_goals', 'total_games', 'total_sets', 'total_rounds', 'total_runs', 'team_runs'], true) && $code === 'over' => $threshold,
            in_array($marketCode, ['total_points', 'team_points', 'total_free_throws', 'ht_total_points', 'first_game_total_points', 'home_team_goals', 'away_team_goals', 'total_games', 'total_sets', 'total_rounds', 'total_runs', 'team_runs'], true) && $code === 'under' => 1.0 - $threshold,
            default => null,
        };

        if ($probability === null) {
            return null;
        }

        $probability = min(0.99, max(0.01, $probability));
        $percent = round($probability * 100, 2);
        $adjusted = clone $prediction;
        $adjusted->probability = $percent;
        $adjusted->confidence = PredictionConfidence::fromScore($percent);
        $adjusted->line = $selectedLine;

        return $adjusted;
    }

    /**
     * Abramowitz-Stegun complementary error function approximation.
     */
    private function erfc(float $x): float
    {
        $t = 1.0 / (1.0 + 0.3275911 * abs($x));
        $polynomial = $t * (0.254829592 + $t * (-0.284496736 + $t * (1.421413741 + $t * (-1.453152027 + $t * 1.061405429))));
        $value = $polynomial * exp(-$x * $x);

        return $x >= 0 ? $value : 2.0 - $value;
    }

    private function lineFromOutcomeText(string $outcome): ?float
    {
        if (preg_match('/^(home|away)\s*\(\s*([+-]?[0-9]+(?:\.[0-9]+)?)\s*\)$/i', trim($outcome), $matches)) {
            $value = (float) $matches[2];

            return strtolower($matches[1]) === 'home' ? -$value : $value;
        }

        if (preg_match('/(?:over|under)\s+([0-9]+(?:\.[0-9]+)?)/i', $outcome, $matches)) {
            return (float) $matches[1];
        }

        if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $outcome, $matches)) {
            return (float) $matches[1];
        }

        return null;
    }

    /**
     * Find the fixture a selection refers to, ignoring the market.
     *
     * Used when the leg's market is not modelled (combo bets, player props) so
     * the slip can still show the model's view of the match itself.
     *
     * @param  array<string, mixed>  $selection
     */
    public function fixtureFor(array $selection): ?Fixture
    {
        $direct = $this->fixtureForOrientation($selection, false);

        if ($direct !== null) {
            return $direct;
        }

        $home = (string) ($selection['home'] ?? '');
        $away = (string) ($selection['away'] ?? '');

        if ($home === '' || $away === '') {
            return null;
        }

        return $this->fixtureForOrientation($selection, true);
    }

    /**
     * @param  array<string, mixed>  $selection
     */
    private function fixtureForOrientation(array $selection, bool $reversed): ?Fixture
    {
        $selectionHome = (string) ($selection['home'] ?? '');
        $selectionAway = (string) ($selection['away'] ?? '');
        $queryHome = $reversed ? $selectionAway : $selectionHome;
        $queryAway = $reversed ? $selectionHome : $selectionAway;

        $best = null;
        $bestScore = 0;

        foreach ($this->candidateFixtures($queryHome, $queryAway, $reversed) as $fixture) {
            $score = min(
                $this->teamMatchScore($fixture->homeTeam->name, $queryHome),
                $this->teamMatchScore($fixture->awayTeam->name, $queryAway),
            );

            if ($score > $bestScore) {
                $best = $fixture;
                $bestScore = $score;
            }

            if ($score === self::MATCH_EXACT) {
                break;
            }
        }

        return $best;
    }

    /**
     * @return Collection<int, Fixture>
     */
    private function candidateFixtures(string $home, string $away, bool $reversed = false): Collection
    {
        $homeTokens = $this->distinctiveTokens($home);
        $awayTokens = $this->distinctiveTokens($away);

        if ($homeTokens === [] && $awayTokens === []) {
            return collect();
        }

        $query = Fixture::query();
        $lookback = $reversed ? now()->subDays(400) : now()->subDays(3);

        $query->where(function (Builder $window) use ($lookback): void {
            $window->whereBetween('kickoff_at', [$lookback, now()->addDays(30)])
                ->orWhere(function (Builder $tennisWindow): void {
                    $tennisWindow->where('sport', 'table_tennis')
                        ->whereBetween('kickoff_at', [now()->subDays(400), now()->addDays(30)]);
                });
        });

        if ($reversed) {
            $query->whereIn('sport', ['table_tennis', 'tennis', 'darts', 'boxing']);
        }

        $this->applyTeamTokens($query, 'homeTeam', $homeTokens);
        $this->applyTeamTokens($query, 'awayTeam', $awayTokens);

        $ids = $query->orderByDesc('kickoff_at')->limit(40)->pluck('id');

        if ($ids->isEmpty()) {
            return collect();
        }

        return Fixture::query()
            ->whereIn('id', $ids)
            ->with(['homeTeam', 'awayTeam', 'predictions.market'])
            ->get();
    }

    /**
     * @param  Builder<Fixture>  $query
     * @param  array<int, string>  $tokens
     */
    private function applyTeamTokens($query, string $relation, array $tokens): void
    {
        if ($tokens === []) {
            return;
        }

        $query->whereHas($relation, function ($builder) use ($tokens): void {
            $builder->where(function ($inner) use ($tokens): void {
                foreach ($tokens as $token) {
                    // Slugs are ASCII-transliterated ("balikesirspor"), while
                    // provider names may carry accents/dotless letters that a
                    // raw name LIKE cannot match from an ASCII booking code.
                    $inner->orWhere('name', 'like', '%'.$token.'%')
                        ->orWhere('slug', 'like', '%'.$token.'%');
                }
            });
        });
    }

    /**
     * @return array<int, string>
     */
    private function distinctiveTokens(string $name): array
    {
        // Apply bookmaker short names ("Hearts" -> "Heart of Midlothian")
        // first, then search by the shared club identity tokens instead of
        // the raw spelling. A slip that says "Talaea El Gaish" must find
        // "El Geish" even though none of the provided words appear in our name.
        $normalized = $this->normalizeTeam($name);
        $rawTokens = array_values(array_filter(
            explode(' ', $normalized),
            fn (string $token): bool => strlen($token) >= 3 && ! in_array($token, ['the', 'club', 'de', 'do', 'da'], true),
        ));
        $tokens = TeamNameKey::tokens($normalized);

        if ($tokens === []) {
            $tokens = $rawTokens;
        }

        return array_values(array_unique([
            ...$rawTokens,
            ...array_filter(
                $tokens,
                fn (string $token): bool => strlen($token) >= 3 && ! in_array($token, ['the', 'club', 'de', 'do', 'da'], true),
            ),
            ...TeamNameKey::searchTokens($name),
        ]));
    }

    private function isSpecialUnmodelledMarket(string $market): bool
    {
        if (str_contains($market, '&')) {
            return true;
        }

        $normalized = $this->normalize($market);

        return str_contains($normalized, '1up')
            || str_contains($normalized, '1 up')
            || str_contains($normalized, '2up')
            || str_contains($normalized, '2 up')
            || str_contains($normalized, 'combo');
    }

    private function marketMatches(string $marketName, string $marketCode, string $needle): bool
    {
        $needle = $this->normalize($needle);

        $aliases = [
            '1x2' => 'match result',
            'match winner' => 'match result',
            'result' => 'match result',
            'both teams to score' => 'btts',
            'gg ng' => 'btts',
            'gg' => 'btts',
            'ng' => 'btts',
            'over under' => 'total goals',
            'total goals 2 5' => 'over under 2 5',
            'total goals 3 5' => 'over under 3 5',
            'total goals 1 5' => 'over under 1 5',
            'total goals 0 5' => 'over under 0 5',
            'half time result' => 'half time result',
            'ht result' => 'half time result',
            'half time full time' => 'half time full time',
            'ht ft' => 'half time full time',
        ];

        $needle = $aliases[$needle] ?? $needle;

        return $this->textMatches($marketName, $needle)
            || $this->textMatches($marketCode, $needle);
    }

    /**
     * How confidently does an official club name match the slip's name?
     *
     * 0 = not the same club, 1 = plausible alias, 2 = substring match,
     * 3 = exact name. Scores let the matcher prefer "Dundee" over
     * "Dundee United" instead of taking whichever fixture comes first.
     */
    private function teamMatchScore(string $official, string $provided): int
    {
        $officialName = $this->normalizeTeam($official);
        $providedName = $this->normalizeTeam($provided);

        if ($officialName === '' || $providedName === '') {
            return 0;
        }

        if ($officialName === $providedName) {
            return self::MATCH_EXACT;
        }

        if (str_contains($officialName, $providedName) || str_contains($providedName, $officialName)) {
            return self::MATCH_SUBSTRING;
        }

        return $this->teamMatches($official, $provided) ? self::MATCH_ALIAS : 0;
    }

    private function teamMatches(string $official, string $provided): bool
    {
        if (TeamNameKey::matches($official, $provided)) {
            return true;
        }

        $official = $this->normalizeTeam($official);
        $provided = $this->normalizeTeam($provided);

        if ($official === '' || $provided === '') {
            return false;
        }

        if ($official === $provided) {
            return true;
        }

        if (str_contains($official, $provided) || str_contains($provided, $official)) {
            return true;
        }

        $officialTokens = array_values(array_filter(explode(' ', $official), fn (string $token): bool => strlen($token) > 1));
        $providedTokens = array_values(array_filter(explode(' ', $provided), fn (string $token): bool => strlen($token) > 1));

        if ($officialTokens === [] || $providedTokens === []) {
            return false;
        }

        $shared = array_intersect($officialTokens, $providedTokens);

        return count($shared) >= min(2, count($officialTokens), count($providedTokens));
    }

    private function normalizeTeam(string $value): string
    {
        $value = $this->normalize($value);
        $value = preg_replace('/\s+(fc|afc|cf|sc|bk|if|ff|fk|kv|sv|vv|bc|aif|sk|nk)$/i', '', $value) ?? $value;

        return $this->teamAlias(trim($value));
    }

    private function teamAlias(string $normalized): string
    {
        return $this->teamAliases[$normalized] ?? $normalized;
    }

    private function textMatches(string $left, string $right): bool
    {
        $left = $this->normalize($left);
        $right = $this->normalize($right);

        if ($left === '' || $right === '') {
            return false;
        }

        return $left === $right || str_contains($left, $right) || str_contains($right, $left);
    }

    private function normalize(string $value): string
    {
        $value = Str::ascii($value);
        $value = Str::lower($value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }
}
