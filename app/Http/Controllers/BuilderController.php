<?php

namespace App\Http\Controllers;

use App\Enums\FixtureStatus;
use App\Models\BookmakerIntegration;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Services\Billing\PlanAccessService;
use App\Services\Bookmakers\BettingSlipService;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\Bookmakers\MarketAvailability;
use App\Services\Prediction\AutoPickService;
use App\Support\SportCatalog;
use App\Support\SportFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BuilderController extends Controller
{
    private const SESSION_KEY = 'builder.selections';

    public function __construct(
        private readonly PlanAccessService $access,
        private readonly BookmakerManager $bookmakers,
    ) {}

    public function index(Request $request): View
    {
        $ids = $this->selectedIds();
        $selections = $this->selectedPredictions($ids);

        $filters = $request->validate([
            'league' => ['nullable', 'integer', 'exists:leagues,id'],
            'market' => ['nullable', 'string', 'max:50'],
            'confidence' => ['nullable', 'in:high,medium,low'],
        ]);

        $user = $request->user();
        $selections = $selections
            ->filter(fn (Prediction $prediction): bool => $this->access->canAccessPrediction($prediction, $user))
            ->values();
        $selectedFixtureIds = $selections->pluck('fixture_id')->all();

        // Only list fixtures that can actually be added. The public "upcoming"
        // scope also keeps live and recently started matches so the prediction
        // desk stays populated, but those predictions are locked and every add
        // button on the builder produced "That prediction is no longer open."
        //
        // Pull a small batch for each enabled sport and interleave them, so a
        // busy football card cannot crowd out the demo sports before the
        // available-list limit is applied.
        $feedBase = fn (): Builder => Fixture::query()
            ->where('status', FixtureStatus::Scheduled->value)
            ->where('kickoff_at', '>', Fixture::predictionCutoff())
            ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData());
        $realSports = SportFeed::realSports($feedBase());
        $demoSports = array_values(array_diff(SportCatalog::keys(), $realSports));
        $sportBatches = [];

        foreach (SportCatalog::keys() as $sport) {
            $sportBatches[$sport] = $this->recommendedQuery($sport, $filters)
                ->orderBy('kickoff_at')
                ->limit(8)
                ->get();
        }

        $fixtures = collect();
        $rounds = collect($sportBatches)->map->count()->max() ?? 0;

        for ($round = 0; $round < $rounds; $round++) {
            foreach ($sportBatches as $batch) {
                if (isset($batch[$round])) {
                    $fixtures->push($batch[$round]);
                }
            }
        }

        $enabledBookmakers = BookmakerIntegration::where('is_enabled', true)
            ->orderBy('name')
            ->get();
        $supportedByBookmaker = $enabledBookmakers
            ->mapWithKeys(fn (BookmakerIntegration $integration): array => [
                $integration->slug => $this->bookmakers->supportedMarketCodes($integration),
            ])
            ->all();
        $isBookable = function (Fixture $fixture, Prediction $prediction) use ($enabledBookmakers): bool {
            $market = $prediction->market;

            if (! $market) {
                return false;
            }

            if ($enabledBookmakers->isEmpty()) {
                return true;
            }

            return $this->bookmakers->supportsDirectCode($fixture, $market->code);
        };

        $available = $fixtures
            ->map(function (Fixture $fixture) use ($filters, $user, $isBookable): ?Prediction {
                if (! empty($filters['market'])) {
                    return $fixture->recommendedPredictions->first(
                        fn (Prediction $prediction): bool => $prediction->market?->code === $filters['market']
                            && $this->access->canAccessPrediction($prediction, $user)
                            && $isBookable($fixture, $prediction),
                    );
                }

                return $fixture->recommendedPredictions
                    ->filter(fn (Prediction $prediction): bool => $this->access->canAccessPrediction($prediction, $user)
                        && $isBookable($fixture, $prediction))
                    ->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability)
                    ->first();
            })
            ->filter()
            ->when($filters['confidence'] ?? null, fn ($predictions, $confidence) => $predictions->filter(fn (Prediction $prediction): bool => $prediction->confidence->value === $confidence))
            ->reject(fn (Prediction $prediction): bool => $prediction->isLocked())
            ->reject(fn (Prediction $prediction): bool => in_array($prediction->fixture_id, $selectedFixtureIds, true))
            ->take(18)
            ->values();

        // Flag bookmakers that cannot book this slip before it is created, so
        // the failure never happens at the bookmaker. SportyBet, for example,
        // has no 0.5 goal line.
        $selectionCodes = $selections
            ->map(fn (Prediction $prediction): ?string => $prediction->market?->code)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $bookmakerSupport = $enabledBookmakers
            ->mapWithKeys(function (BookmakerIntegration $integration) use ($supportedByBookmaker, $selections, $selectionCodes): array {
                $supported = $supportedByBookmaker[$integration->slug] ?? [];
                $blockers = [];

                foreach ($selections as $prediction) {
                    $market = $prediction->market;

                    if (! $market) {
                        continue;
                    }

                    if (! in_array($market->code, $supported, true)) {
                        $blockers[] = $market->name;

                        continue;
                    }

                    if ($prediction->fixture && $prediction->fixture->kickoff_at?->gt(
                        now()->addDays(BettingSlipService::BOOKMAKER_LISTING_WINDOW_DAYS),
                    )) {
                        $blockers[] = $prediction->fixture->fixtureLabel().' — listed closer to kick-off';

                        continue;
                    }

                    if ($prediction->fixture && ! in_array(
                        $integration->slug,
                        $this->bookmakers->directBookmakersForFixture($prediction->fixture, $market->code),
                        true,
                    )) {
                        $blockers[] = $prediction->fixture->fixtureLabel().' — '.$market->name;

                        continue;
                    }

                    // An unpriced line fails at the bookmaker even when it
                    // carries the market, so check the exact line too.
                    if ($prediction->fixture && MarketAvailability::supportsSelection(
                        $prediction->fixture,
                        $integration->slug,
                        $market->code,
                        $prediction->outcome_code,
                        $prediction->line,
                    ) === false) {
                        $blockers[] = $prediction->fixture->fixtureLabel().' — '.$market->name;
                    }
                }

                return [$integration->slug => [
                    'supported' => $selectionCodes === [] || $blockers === [],
                    'missing' => array_values(array_unique($blockers)),
                ]];
            })
            ->all();

        return view('builder.index', [
            'selections' => $selections,
            'bookmakerSupport' => $bookmakerSupport,
            'available' => $available,
            'bookmakers' => $enabledBookmakers,
            'leagues' => League::filterOptions(fn (Builder $query) => SportFeed::constrain(
                $query
                    ->where('status', FixtureStatus::Scheduled->value)
                    ->where('kickoff_at', '>', Fixture::predictionCutoff())
                    ->whereHas('predictions', fn ($prediction) => $prediction->recommended()->reliableData()),
                $realSports,
                $demoSports,
            )),
            'markets' => PredictionMarket::active()
                ->whereHas('predictions', fn (Builder $prediction) => $prediction->where('is_recommended', true))
                ->when(! $this->access->hasPremium($user), fn ($query) => $query->whereIn('code', config('plans.free_markets', [])))
                ->get(),
            'filters' => $filters,
            'selectedFixtureIds' => $selectedFixtureIds,
            'preferredBookmaker' => $request->string('bookmaker')->toString(),
            'selectionLimit' => $this->access->maxBuilderSelections($request->user()),
            'autoPick' => [
                'presets' => config('plans.auto_pick_presets', [2, 5, 10, 20]),
                'max_target' => $this->access->maxAutoPickTarget($user),
                'date' => 'today',
            ],
        ]);
    }

    public function autoPick(Request $request, AutoPickService $autoPick): RedirectResponse
    {
        $validated = $request->validate([
            'target_odds' => [
                'required',
                'numeric',
                'min:1.1',
                'max:'.(float) config('plans.auto_pick_premium_max_target', 50.0),
            ],
            'date' => [
                'required',
                Rule::in(AutoPickService::DATE_FILTERS),
            ],
        ]);

        $user = $request->user();
        $targetOdds = round((float) $validated['target_odds'], 2);

        if (! $this->access->canAutoPickTarget($targetOdds, $user)) {
            return redirect()->route('pricing')->with(
                'error',
                'Auto-pick targets above '.number_format($this->access->maxAutoPickTarget($user), 2)
                .' odds are part of Pro. Upgrade to unlock 5, 10 and 20 odds.',
            );
        }

        $result = $autoPick->pick($user, $validated['date'], $targetOdds);

        if ($result['selections']->isEmpty()) {
            return back()->withInput()->with('error', $result['message']);
        }

        $ids = $result['selections']
            ->map(fn (array $selection): int => $selection['prediction']->id)
            ->values()
            ->all();

        Session::put(self::SESSION_KEY, $ids);

        return redirect()->route('builder.index')
            ->with($result['reached'] ? 'success' : 'warning', $result['message']);
    }

    public function add(Request $request, Prediction $prediction): RedirectResponse|JsonResponse
    {
        $prediction->loadMissing(['fixture', 'market']);
        $wantsJson = $request->expectsJson();

        $fail = function (string $message, int $status = 422, array $extra = []) use ($wantsJson) {
            if ($wantsJson) {
                return response()->json(['ok' => false, 'message' => $message] + $extra, $status);
            }

            return back()->with('error', $message);
        };

        if ($prediction->isLocked() || ! $prediction->fixture->isPredictionOpen() || ! $prediction->market->is_active) {
            return $fail('That prediction is no longer open.');
        }

        if (! $this->access->canAccessMarket($prediction->market->code, $request->user())) {
            if ($wantsJson) {
                return response()->json([
                    'ok' => false,
                    'message' => 'That market is part of Pro access. Choose a plan to unlock it.',
                    'upgrade' => true,
                    'pricing_url' => route('pricing'),
                ], 403);
            }

            return redirect()->route('pricing')->with('error', 'That market is part of Pro access. Choose a plan to unlock it.');
        }

        if (! $this->bookmakers->supportsDirectCode($prediction->fixture, $prediction->market->code)) {
            return $fail('No enabled bookmaker is currently listing this fixture for a direct code. Choose a different recommended pick.');
        }

        $ids = $this->selectedIds();

        if (count($ids) >= $this->access->maxBuilderSelections($request->user())) {
            $message = 'Your current plan allows '.$this->access->maxBuilderSelections($request->user()).' selections. Upgrade for up to 20.';

            if ($wantsJson) {
                return response()->json([
                    'ok' => false,
                    'message' => $message,
                    'upgrade' => true,
                    'pricing_url' => route('pricing'),
                ], 422);
            }

            return redirect()->route('pricing')->with('error', $message);
        }

        if (in_array($prediction->id, $ids, true)) {
            if ($wantsJson) {
                return response()->json([
                    'ok' => true,
                    'already' => true,
                    'count' => count($ids),
                    'message' => 'That prediction is already in your builder.',
                ]);
            }

            return back()->with('info', 'That prediction is already in your builder.');
        }

        $predictions = $this->selectedPredictions($ids);
        if ($predictions->contains(fn (Prediction $selected): bool => $selected->fixture_id === $prediction->fixture_id)) {
            return $fail('A bookmaker slip can only contain one selection from each match. Remove the existing selection first.');
        }

        $ids[] = $prediction->id;
        Session::put(self::SESSION_KEY, array_values(array_unique($ids)));

        if ($wantsJson) {
            return response()->json([
                'ok' => true,
                'count' => count($ids),
                'message' => 'Added to your prediction builder.',
            ]);
        }

        return back()->with('success', 'Added to your prediction builder.');
    }

    public function remove(Prediction $prediction): RedirectResponse
    {
        $ids = array_values(array_filter($this->selectedIds(), fn (int $id): bool => $id !== $prediction->id));
        Session::put(self::SESSION_KEY, $ids);

        return back()->with('success', 'Selection removed.');
    }

    public function clear(): RedirectResponse
    {
        Session::forget(self::SESSION_KEY);

        return back()->with('success', 'Builder cleared.');
    }

    public function store(Request $request, BettingSlipService $slips): RedirectResponse
    {
        $validated = $request->validate([
            'bookmaker' => ['required', 'string', 'exists:bookmaker_integrations,slug'],
        ]);

        $ids = $this->selectedIds();

        if ($ids === []) {
            throw ValidationException::withMessages(['selections' => 'Add at least one prediction before generating a slip.']);
        }

        $bookmaker = BookmakerIntegration::query()
            ->where('slug', $validated['bookmaker'])
            ->where('is_enabled', true)
            ->firstOrFail();

        $predictions = Prediction::query()
            ->with(['fixture', 'market'])
            ->whereIn('id', $ids)
            ->get();

        $unbookable = $predictions->first(
            fn (Prediction $prediction): bool => ! in_array(
                $bookmaker->slug,
                $this->bookmakers->directBookmakersForFixture(
                    $prediction->fixture,
                    (string) $prediction->market?->code,
                ),
                true,
            ),
        );

        if ($unbookable !== null) {
            throw ValidationException::withMessages([
                'selections' => ($unbookable->fixture?->fixtureLabel() ?? 'A selection')
                    .' is not currently listed by '.$bookmaker->name.' for a direct code. Remove that pick or choose another bookmaker.',
            ]);
        }

        $slip = $slips->create($request->user(), $validated['bookmaker'], $ids);

        if ($request->user() === null) {
            $guestSlips = (array) Session::get('guest_slips', []);
            $guestSlips[] = $slip->id;
            Session::put('guest_slips', array_values(array_unique(array_map('intval', $guestSlips))));
        }

        Session::forget(self::SESSION_KEY);

        return redirect()->route('slips.show', $slip->share_token)
            ->with('success', 'Betting slip created. Review your selections and generate a bookmaker code.');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function recommendedQuery(string $sport, array $filters): Builder
    {
        $base = fn (): Builder => Fixture::query()
            ->where('status', FixtureStatus::Scheduled->value)
            ->where('kickoff_at', '>', Fixture::predictionCutoff())
            ->whereHas('predictions', fn (Builder $prediction) => $prediction->recommended()->reliableData())
            ->with([
                'league',
                'homeTeam',
                'awayTeam',
                'predictions.market',
                'recommendedPredictions' => fn ($relation) => $relation->with('market')->orderByDesc('probability'),
            ]);

        return SportFeed::forSport($base(), $sport)
            ->when($filters['league'] ?? null, fn (Builder $query, $league) => $query->where('league_id', $league))
            ->when($filters['market'] ?? null, function (Builder $query, string $market): void {
                $query->whereHas('predictions', fn (Builder $prediction) => $prediction
                    ->recommended()
                    ->whereHas('market', fn (Builder $marketQuery) => $marketQuery->where('code', $market)));
            })
            ->when($filters['confidence'] ?? null, function (Builder $query, string $confidence): void {
                $query->whereHas('predictions', fn (Builder $prediction) => $prediction
                    ->recommended()
                    ->where('confidence', $confidence));
            });
    }

    /**
     * @return array<int, int>
     */
    private function selectedIds(): array
    {
        $ids = Session::get(self::SESSION_KEY, []);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Prediction>
     */
    private function selectedPredictions(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $predictions = Prediction::query()
            ->with(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market'])
            ->whereIn('id', $ids)
            ->get();

        $validIds = $predictions
            ->filter(fn (Prediction $prediction): bool => $prediction->fixture && $prediction->fixture->isPredictionOpen() && ! $prediction->isLocked())
            ->pluck('id')
            ->all();

        if (count($validIds) !== count($ids)) {
            Session::put(self::SESSION_KEY, $validIds);
        }

        return $predictions->filter(fn (Prediction $prediction): bool => in_array($prediction->id, $validIds, true))->values();
    }
}
