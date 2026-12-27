<?php

namespace App\Http\Controllers;

use App\Enums\PredictionConfidence;
use App\Models\BookmakerIntegration;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Bookmakers\BookingCodeResolver;
use App\Services\Bookmakers\PredictionMatcher;
use App\Services\Bookmakers\SlipTextParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class BetAnalyzerController extends Controller
{
    /**
     * Show the code-first analyzer.
     */
    public function index(Request $request, PlanAccessService $access): View
    {
        return view('analyzer.index', $this->viewData($request->user(), $access));
    }

    /**
     * Resolve a booking code and analyse every leg automatically.
     *
     * No manual leg entry: the code is resolved from a stored Betly slip or a
     * configured bookmaker lookup endpoint. If neither is available, the user
     * can paste the slip text once and Betly parses all legs.
     */
    public function analyze(
        Request $request,
        BookingCodeResolver $resolver,
        PredictionMatcher $matcher,
        SlipTextParser $parser,
        PlanAccessService $access,
    ): View|RedirectResponse {
        $user = $request->user();
        $analyzerAccess = $access->analyzerAccess($user);

        if (! $analyzerAccess['allowed'] && $analyzerAccess['can_start'] && $user) {
            $access->startAnalyzerTrial($user);
            $user->refresh();
            $analyzerAccess = $access->analyzerAccess($user);
        }

        if (! $analyzerAccess['allowed']) {
            if ($analyzerAccess['reason'] === 'sign_in') {
                return redirect()->route('login')->with('error', 'Sign in to start your 3-day Analyzer trial.');
            }

            return view('analyzer.index', $this->viewData($user, $access, [
                'analyzerMessage' => $this->analyzerLockMessage($analyzerAccess),
            ]));
        }

        $validated = $request->validate([
            'code' => ['nullable', 'required_without:slip_text', 'string', 'max:120'],
            'bookmaker' => ['nullable', 'string', 'max:40'],
            'slip_text' => ['nullable', 'string', 'max:8000'],
        ]);

        $code = $this->extractCode((string) ($validated['code'] ?? ''));
        $bookmaker = $validated['bookmaker'] ?? null;

        $resolved = $resolver->resolve($code, $bookmaker);

        $selections = $resolved['selections'];
        $source = $resolved['source'];
        $lookupMessage = null;

        if (! $resolved['found'] && filled($validated['slip_text'] ?? null)) {
            $selections = $parser->parse((string) $validated['slip_text']);
            $source = 'Pasted slip';
        }

        if ($selections === []) {
            return view('analyzer.index', $this->viewData($user, $access, [
                'code' => $code,
                'lookupMessage' => $resolved['message'],
            ]));
        }

        [$rows, $unmatched] = $this->rows($selections, $matcher);

        if ($rows->isEmpty()) {
            return back()
                ->withInput()
                ->with('error', 'We found the games but could not match them to the current model dataset. Try another code or paste the slip text.');
        }

        return view('analyzer.index', $this->viewData($user, $access, [
            'result' => $this->buildResult($rows),
            'unmatched' => $unmatched,
            'code' => $code,
            'source' => $source,
            'lookupMessage' => $lookupMessage,
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function viewData(?User $user, PlanAccessService $access, array $data = []): array
    {
        return array_merge([
            'bookmakers' => BookmakerIntegration::query()->where('is_enabled', true)->orderBy('name')->get(),
            'result' => null,
            'unmatched' => [],
            'code' => null,
            'source' => null,
            'lookupMessage' => null,
            'analyzerMessage' => null,
            'analyzerAccess' => $access->analyzerAccess($user),
        ], $data);
    }

    /**
     * @param  array<string, mixed>  $analyzerAccess
     */
    private function analyzerLockMessage(array $analyzerAccess): string
    {
        return match ($analyzerAccess['reason'] ?? null) {
            'verify_email' => 'Verify your email address to start your 3-day Analyzer trial.',
            'trial_expired' => 'Your 3-day Analyzer trial has ended. Upgrade to Pro to keep analysing booking codes.',
            'sign_in' => 'Sign in to start your 3-day Analyzer trial.',
            default => 'The Analyzer is available on Pro.',
        };
    }

    private function extractCode(string $code): string
    {
        $code = trim($code);

        if (preg_match('#/slip/([A-Za-z0-9]+)#', $code, $matches)) {
            return $matches[1];
        }

        if (preg_match('/BETLY-?(\d+)/i', $code, $matches)) {
            return 'BETLY-'.$matches[1];
        }

        return $code;
    }

    /**
     * Turn normalized selections into analysable rows, matching scraped/text
     * selections to model predictions where necessary.
     *
     * @param  array<int, array<string, mixed>>  $selections
     * @return array{0: Collection<int, array<string, mixed>>, 1: array<int, string>}
     */
    private function rows(array $selections, PredictionMatcher $matcher): array
    {
        $rows = collect();
        $unmatched = [];

        foreach ($selections as $selection) {
            $label = $this->fixtureLabel($selection);
            $odds = isset($selection['odds']) && is_numeric($selection['odds']) ? (float) $selection['odds'] : null;
            $implied = $odds !== null && $odds > 1 ? round(100 / $odds, 1) : null;
            $modelProbability = null;
            $confidence = null;
            $fairOdds = null;
            $fixtureId = null;

            if (($selection['probability'] ?? null) !== null) {
                $modelProbability = (float) $selection['probability'];
                $confidence = PredictionConfidence::fromScore($modelProbability);
                $fairOdds = $modelProbability > 0 ? round(100 / $modelProbability, 2) : null;
            } else {
                $prediction = $matcher->match($selection);

                if ($prediction) {
                    $fixtureId = $prediction->fixture_id;
                    $modelProbability = (float) $prediction->probability;
                    $confidence = $prediction->confidence;
                    $fairOdds = $prediction->fairOdds();
                    $label = $prediction->fixture->homeTeam->name.' vs '.$prediction->fixture->awayTeam->name;
                    $selection['league'] = $selection['league'] ?? $prediction->fixture->league?->short_name;
                    $selection['kickoff'] = $selection['kickoff'] ?? $prediction->fixture->kickoff_at;
                } else {
                    // The leg's market may not be modelled (bet-builder combos,
                    // player props). Keep the fixture so the game still gets the
                    // model's own pick, without pretending to score the combo.
                    $fixture = $matcher->fixtureFor($selection);

                    if ($fixture) {
                        $fixtureId = $fixture->id;
                        $selection['league'] = $selection['league'] ?? $fixture->league?->short_name;
                        $selection['kickoff'] = $selection['kickoff'] ?? $fixture->kickoff_at;
                    }
                }
            }

            $probability = $modelProbability ?? $implied;
            $source = $modelProbability !== null ? 'model' : ($implied !== null ? 'market' : 'none');

            if ($probability === null) {
                $unmatched[] = $label.' — '.($selection['market'] ?? '').': '.($selection['outcome'] ?? '');
            }

            $rows->push([
                'fixture' => $label,
                'fixture_id' => $fixtureId,
                'league' => $selection['league'] ?? null,
                'kickoff' => $selection['kickoff'] ?? null,
                'market' => $selection['market'] ?? '',
                'outcome' => $selection['outcome'] ?? '',
                'odds' => $odds,
                'model_probability' => $modelProbability,
                'implied_probability' => $implied,
                'probability' => $probability,
                'probability_source' => $source,
                'confidence' => $confidence,
                'fair_odds' => $fairOdds,
                'market_code' => $selection['market_code'] ?? null,
                'outcome_code' => $selection['outcome_code'] ?? null,
                'requires_components' => $this->requiresComponents($selection),
                'sample' => null,
                'low_data' => false,
            ]);
        }

        $this->attachSampleSizes($rows);

        return [$rows, $unmatched];
    }

    /**
     * Mark legs where at least one side has almost no match history. Those
     * probabilities come from league base rates rather than the teams
     * themselves, so the UI must not present them as a normal model read.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function attachSampleSizes(Collection $rows): void
    {
        $fixtureIds = $rows->pluck('fixture_id')->filter()->unique()->values();

        if ($fixtureIds->isEmpty()) {
            return;
        }

        $fixtures = Fixture::query()->whereIn('id', $fixtureIds)->get(['id', 'home_team_id', 'away_team_id']);
        $teamIds = $fixtures->pluck('home_team_id')->merge($fixtures->pluck('away_team_id'))->unique()->values();

        if ($teamIds->isEmpty()) {
            return;
        }

        $samples = [];

        Fixture::query()
            ->where('status', 'finished')
            ->whereIn('home_team_id', $teamIds)
            ->selectRaw('home_team_id as team_id, count(*) as total')
            ->groupBy('home_team_id')
            ->get()
            ->each(function (object $row) use (&$samples): void {
                $samples[(int) $row->team_id] = ($samples[(int) $row->team_id] ?? 0) + (int) $row->total;
            });

        Fixture::query()
            ->where('status', 'finished')
            ->whereIn('away_team_id', $teamIds)
            ->selectRaw('away_team_id as team_id, count(*) as total')
            ->groupBy('away_team_id')
            ->get()
            ->each(function (object $row) use (&$samples): void {
                $samples[(int) $row->team_id] = ($samples[(int) $row->team_id] ?? 0) + (int) $row->total;
            });

        $byId = $fixtures->keyBy('id');

        $rows->transform(function (array $row) use ($byId, $samples): array {
            $fixture = $row['fixture_id'] !== null ? $byId->get($row['fixture_id']) : null;

            if ($fixture === null) {
                return $row;
            }

            $sample = min(
                $samples[$fixture->home_team_id] ?? 0,
                $samples[$fixture->away_team_id] ?? 0,
            );

            $row['sample'] = $sample;
            $row['low_data'] = $sample < 3;

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $selection
     */
    private function requiresComponents(array $selection): bool
    {
        $market = strtolower((string) ($selection['market'] ?? ''));
        $outcome = strtolower((string) ($selection['outcome'] ?? ''));

        return str_contains($market, 'betbuilder')
            || str_contains($market, 'bet builder')
            || str_contains($outcome, 'betbuilder')
            || str_contains($outcome, 'bet builder');
    }

    /**
     * @param  array<string, mixed>  $selection
     */
    private function fixtureLabel(array $selection): string
    {
        return trim(($selection['home'] ?? '').' vs '.($selection['away'] ?? ''));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function buildResult(Collection $rows): array
    {
        $modelRows = $rows->filter(fn (array $row): bool => $row['model_probability'] !== null);
        $marketRows = $rows->filter(fn (array $row): bool => $row['implied_probability'] !== null);
        $count = $rows->count();

        $combinedModel = $count > 0 && $modelRows->count() === $count
            ? $modelRows->reduce(fn (float $carry, array $row): float => $carry * ($row['model_probability'] / 100), 1.0) * 100
            : null;

        $combinedMarket = $count > 0 && $marketRows->count() === $count
            ? $marketRows->reduce(fn (float $carry, array $row): float => $carry * ($row['implied_probability'] / 100), 1.0) * 100
            : null;

        $available = $rows->filter(fn (array $row): bool => $row['probability'] !== null);
        $combinedPartial = $available->isNotEmpty()
            ? $available->reduce(fn (float $carry, array $row): float => $carry * ($row['probability'] / 100), 1.0) * 100
            : 0.0;

        $combined = $combinedModel ?? $combinedMarket ?? $combinedPartial;
        $source = $combinedModel !== null ? 'model' : ($combinedMarket !== null ? 'market' : 'partial');

        $duplicateFixtures = $rows
            ->groupBy('fixture')
            ->filter(fn (Collection $group): bool => $group->count() > 1)
            ->count();

        $belowEven = $rows->filter(fn (array $row): bool => $row['probability'] !== null && $row['probability'] < 50)->count();
        $weakest = $rows->filter(fn (array $row): bool => $row['probability'] !== null)->sortBy('probability')->first();

        return [
            'legs' => $rows->values()->all(),
            'count' => $count,
            'model_count' => $modelRows->count(),
            'market_count' => $marketRows->count(),
            'combined_probability' => round($combined, 4),
            // Pass the raw percentages so the view can show "<0.1%" for very
            // long slips instead of rounding them down to a flat 0.0%.
            'combined_model' => $combinedModel,
            'combined_partial' => $modelRows->isNotEmpty() ? round($combinedPartial, 4) : null,
            'combined_market' => $combinedMarket,
            'combined_source' => $source,
            'fair_odds' => $combined > 0 ? round(100 / $combined, 2) : null,
            'average_leg' => round($rows->avg('probability') ?? 0, 1),
            'weakest' => $weakest,
            'duplicate_fixtures' => $duplicateFixtures,
            'below_even' => $belowEven,
            'grade' => $this->grade($combined),
            'flags' => $this->flags($rows, $duplicateFixtures, $belowEven),
            'suggestions' => $this->suggestions($rows),
        ];
    }

    /**
     * For every fixture on the slip, surface the model's highest-probability
     * market as a suggested alternative pick. Trivial or low-information
     * markets (e.g. over 0.5 goals) are excluded so the suggestion is useful.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function suggestions(Collection $rows): array
    {
        $fixtureIds = $rows->pluck('fixture_id')->filter()->unique()->values();

        if ($fixtureIds->isEmpty()) {
            return [];
        }

        $allowedMarkets = [
            'match_result',
            'double_chance',
            'draw_no_bet',
            'btts',
            'over_under_1_5',
            'over_under_2_5',
            'over_under_3_5',
        ];

        $predictions = Prediction::query()
            ->whereIn('fixture_id', $fixtureIds)
            ->whereHas('market', fn ($query) => $query->whereIn('code', $allowedMarkets))
            ->with(['market', 'fixture'])
            ->get()
            ->groupBy('fixture_id');

        $suggestions = [];
        $seen = [];

        foreach ($rows as $row) {
            $fixtureId = $row['fixture_id'] ?? null;

            if ($fixtureId === null || isset($seen[$fixtureId])) {
                continue;
            }

            $seen[$fixtureId] = true;
            $group = $predictions->get($fixtureId);

            if (! $group || $group->isEmpty()) {
                continue;
            }

            /** @var Prediction $best */
            $best = $group->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability)->first();
            $probability = (float) $best->probability;
            $currentProbability = $row['probability'] !== null ? (float) $row['probability'] : null;

            $suggestions[] = [
                'prediction_id' => $best->id,
                'can_add' => $best->fixture?->isPredictionOpen() ?? false,
                'fixture' => $row['fixture'],
                'kickoff' => $row['kickoff'] ?? $best->fixture?->kickoff_at,
                'market_code' => $best->market->code,
                'market' => $this->marketLabel($best->market->code, $best->market->name),
                'outcome_code' => $best->outcome_code,
                'outcome' => $best->outcome_label,
                'probability' => round($probability, 1),
                'fair_odds' => $probability > 0 ? round(100 / $probability, 2) : null,
                'strength' => $this->strength($probability),
                'current_probability' => $currentProbability !== null ? round($currentProbability, 1) : null,
                'low_data' => (bool) ($row['low_data'] ?? false),
                'is_current' => $row['market_code'] === $best->market->code
                    && ($row['outcome_code'] ?? null) === $best->outcome_code,
            ];
        }

        usort($suggestions, fn (array $a, array $b): int => $b['probability'] <=> $a['probability']);

        return $suggestions;
    }

    /**
     * Human-readable market name for the suggestion table, using the goal line
     * from the canonical code so "Total Goals 1.5" reads as "Over/Under 1.5".
     */
    private function marketLabel(string $code, string $fallback): string
    {
        if (preg_match('/^over_under_([0-9]+)_([0-9]+)$/', $code, $matches)) {
            return 'Over/Under '.$matches[1].'.'.$matches[2];
        }

        return $fallback;
    }

    /**
     * A short confidence band for a suggested pick. Wording stays descriptive
     * because no probability is a guarantee.
     *
     * @return array{label: string, tone: string}
     */
    private function strength(float $probability): array
    {
        return match (true) {
            $probability >= 75 => ['label' => 'Strong', 'tone' => 'emerald'],
            $probability >= 65 => ['label' => 'Solid', 'tone' => 'amber'],
            default => ['label' => 'Lean', 'tone' => 'slate'],
        };
    }

    /**
     * @return array{label: string, tone: string, note: string}
     */
    private function grade(float $combined): array
    {
        return match (true) {
            $combined >= 60 => [
                'label' => 'Strong',
                'tone' => 'emerald',
                'note' => 'The model gives this slip a high chance of landing, but no bet is guaranteed.',
            ],
            $combined >= 35 => [
                'label' => 'Moderate',
                'tone' => 'amber',
                'note' => 'A realistic slip with meaningful risk. Consider trimming the weakest leg.',
            ],
            $combined >= 15 => [
                'label' => 'Risky',
                'tone' => 'orange',
                'note' => 'Several legs need to fall your way. Stake carefully, if at all.',
            ],
            default => [
                'label' => 'Long shot',
                'tone' => 'rose',
                'note' => 'The combined probability is low. Treat this as a long shot, not a plan.',
            ],
        };
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function flags(Collection $rows, int $duplicateFixtures, int $belowEven): array
    {
        $flags = [];
        $count = $rows->count();
        $modelCount = $rows->filter(fn (array $row): bool => $row['model_probability'] !== null)->count();
        $unsupported = $rows->filter(fn (array $row): bool => $row['market_code'] === null && $row['model_probability'] === null)->count();
        $builderLegs = $rows->filter(fn (array $row): bool => $row['requires_components'] ?? false)->count();

        if ($count >= 8) {
            $flags[] = 'This slip has '.$count.' legs. Long accumulators multiply risk quickly.';
        }

        if ($modelCount === 0) {
            $flags[] = 'No leg is in the current model dataset — the verdict uses bookmaker-implied odds.';
        } elseif ($modelCount < $count) {
            $flags[] = 'Model coverage: '.$modelCount.'/'.$count.' legs. The rest use bookmaker-implied odds.';
        }

        if ($builderLegs > 0) {
            $flags[] = $builderLegs.' BetBuilder '.($builderLegs === 1 ? 'leg does' : 'legs do')
                .' not include the individual selections inside the builder, so only the bookmaker-implied price can be shown.';
        }

        if ($unsupported > 0) {
            $flags[] = $unsupported.' '.($unsupported === 1 ? 'leg uses a market' : 'legs use markets')
                .' outside the 14 supported markets and '.($unsupported === 1 ? 'is' : 'are').' scored from bookmaker odds only.';
        }

        $thin = $rows->filter(fn (array $row): bool => $row['model_probability'] !== null && ($row['low_data'] ?? false))->count();

        if ($thin > 0) {
            $flags[] = $thin.' '.($thin === 1 ? 'leg has' : 'legs have')
                .' little recent data for at least one team, so '.($thin === 1 ? 'its score leans' : 'those scores lean')
                .' on league averages rather than the teams themselves.';
        }

        if ($duplicateFixtures > 0) {
            $flags[] = 'More than one leg comes from the same match, so those probabilities are correlated and not independent.';
        }

        if ($belowEven > 0) {
            $flags[] = $belowEven.' '.($belowEven === 1 ? 'leg is' : 'legs are').' below a 50% chance.';
        }

        $weakest = $rows->filter(fn (array $row): bool => $row['probability'] !== null)->sortBy('probability')->first();

        if ($weakest && $weakest['probability'] < 40) {
            $flags[] = 'The weakest leg is '.$weakest['fixture'].' ('.$weakest['outcome'].', '
                .number_format($weakest['probability'], 1).'%).';
        }

        return $flags;
    }
}
