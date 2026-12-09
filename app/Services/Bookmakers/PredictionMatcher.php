<?php

namespace App\Services\Bookmakers;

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
        $home = (string) ($selection['home'] ?? '');
        $away = (string) ($selection['away'] ?? '');
        $marketCode = $selection['market_code'] ?? null;
        $outcomeCode = $selection['outcome_code'] ?? null;

        $best = null;
        $bestScore = 0;

        foreach ($this->candidateFixtures($home, $away) as $fixture) {
            $score = min(
                $this->teamMatchScore($fixture->homeTeam->name, $home),
                $this->teamMatchScore($fixture->awayTeam->name, $away),
            );

            if ($score === 0) {
                continue;
            }

            // Prefer the fixture whose clubs match the slip exactly. A fuzzy
            // match can otherwise pick "Dundee United" for a slip that says
            // "Dundee", and the wrong probability would look authoritative.
            if ($score > $bestScore) {
                $best = $fixture;
                $bestScore = $score;
            }

            if ($score === self::MATCH_EXACT) {
                $best = $fixture;

                break;
            }
        }

        if (! $best) {
            return null;
        }

        return $best->predictions->first(function (Prediction $prediction) use ($selection, $marketCode, $outcomeCode): bool {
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
        $home = (string) ($selection['home'] ?? '');
        $away = (string) ($selection['away'] ?? '');

        $best = null;
        $bestScore = 0;

        foreach ($this->candidateFixtures($home, $away) as $fixture) {
            $score = min(
                $this->teamMatchScore($fixture->homeTeam->name, $home),
                $this->teamMatchScore($fixture->awayTeam->name, $away),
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
    private function candidateFixtures(string $home, string $away): Collection
    {
        $homeTokens = $this->distinctiveTokens($home);
        $awayTokens = $this->distinctiveTokens($away);

        if ($homeTokens === [] && $awayTokens === []) {
            return collect();
        }

        $query = Fixture::query()->upcoming();

        $this->applyTeamTokens($query, 'homeTeam', $homeTokens);
        $this->applyTeamTokens($query, 'awayTeam', $awayTokens);

        $ids = $query->orderBy('kickoff_at')->limit(40)->pluck('id');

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
                    $inner->orWhere('name', 'like', '%'.$token.'%');
                }
            });
        });
    }

    /**
     * @return array<int, string>
     */
    private function distinctiveTokens(string $name): array
    {
        $normalized = $this->normalizeTeam($name);
        $tokens = array_values(array_filter(
            explode(' ', $normalized),
            fn (string $token): bool => strlen($token) >= 3 && ! in_array($token, ['the', 'club', 'de', 'do', 'da'], true),
        ));

        return $tokens;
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
