<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Enums\BookingCodeStatus;
use App\Http\Controllers\Controller;
use App\Models\BettingSlip;
use App\Models\BookmakerIntegration;
use App\Models\Prediction;
use App\Services\Bookmakers\BettingSlipService;
use App\Services\Bookmakers\BookmakerManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SlipController extends Controller
{
    public function __construct(private readonly BettingSlipService $slips) {}

    public function index(Request $request): JsonResponse
    {
        $slips = BettingSlip::query()
            ->with(['bookmaker', 'selections.fixture', 'selections.prediction.result'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (BettingSlip $slip): array => $this->payload($slip))
            ->values();

        return response()->json(['data' => $slips]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bookmaker' => ['required', 'string', 'exists:bookmaker_integrations,slug'],
            'prediction_ids' => [
                'required',
                'array',
                'min:1',
                Rule::when($request->user()?->isAdmin() !== true, 'max:20'),
            ],
            'prediction_ids.*' => ['integer', 'exists:predictions,id'],
            'stake' => ['nullable', 'numeric', 'min:0', 'max:5000000'],
        ]);

        $bookmaker = BookmakerIntegration::query()
            ->where('slug', $validated['bookmaker'])
            ->where('is_enabled', true)
            ->firstOrFail();

        $predictions = Prediction::query()
            ->with(['fixture', 'market'])
            ->whereIn('id', $validated['prediction_ids'])
            ->get();

        $bookmakerManager = app(BookmakerManager::class);
        $unbookable = $predictions->first(
            fn (Prediction $prediction): bool => ! in_array(
                $bookmaker->slug,
                $bookmakerManager->directBookmakersForFixture(
                    $prediction->fixture,
                    (string) $prediction->market?->code,
                ),
                true,
            ),
        );

        if ($unbookable !== null) {
            return response()->json([
                'message' => ($unbookable->fixture?->fixtureLabel() ?? 'A selection')
                    .' is not currently listed by an enabled bookmaker for a direct code. Remove it and try again.',
                'errors' => [
                    'prediction_ids' => [
                        'This selection cannot be converted into a direct booking code right now.',
                    ],
                ],
            ], 422);
        }

        $slip = $this->slips->create(
            $request->user(),
            $validated['bookmaker'],
            $validated['prediction_ids'],
        );

        $meta = ['created_from' => 'mobile_app'];

        if (isset($validated['stake'])) {
            $meta['stake'] = (float) $validated['stake'];
        }

        $slip->forceFill([
            'meta' => array_merge($slip->meta ?? [], $meta),
        ])->save();

        try {
            $this->slips->generateCode($slip->fresh());
        } catch (Throwable $exception) {
            // Code generation is best-effort; the slip itself is already saved.
            report($exception);
        }

        $slip = $slip->fresh(['bookmaker', 'selections', 'bookingCodes']);

        return response()->json(['data' => $this->payload($slip)], 201);
    }

    public function show(Request $request, BettingSlip $bettingSlip): JsonResponse
    {
        abort_unless($bettingSlip->user_id === $request->user()->id, 404);

        return response()->json([
            'data' => $this->payload($bettingSlip->load(['bookmaker', 'selections.fixture', 'selections.prediction.result', 'bookingCodes'])),
        ]);
    }

    public function keep(Request $request, BettingSlip $bettingSlip): JsonResponse
    {
        $this->authorizeOwner($request, $bettingSlip);
        $bettingSlip->markKept();

        return response()->json([
            'data' => $this->payload($bettingSlip->fresh(['bookmaker', 'selections.fixture', 'selections.prediction.result'])),
        ]);
    }

    public function celebrate(Request $request, BettingSlip $bettingSlip): JsonResponse
    {
        $this->authorizeOwner($request, $bettingSlip);
        $bettingSlip->markCelebrated();

        return response()->json([
            'data' => $this->payload($bettingSlip->fresh(['bookmaker', 'selections.fixture', 'selections.prediction.result'])),
        ]);
    }

    public function destroy(Request $request, BettingSlip $bettingSlip): JsonResponse
    {
        $this->authorizeOwner($request, $bettingSlip);
        $bettingSlip->bookingCodes()->delete();
        $bettingSlip->selections()->delete();
        $bettingSlip->delete();

        return response()->json(['data' => ['deleted' => true, 'id' => $bettingSlip->id]]);
    }

    private function authorizeOwner(Request $request, BettingSlip $bettingSlip): void
    {
        abort_unless(
            $bettingSlip->user_id === $request->user()?->id || $request->user()?->isAdmin(),
            404,
        );
    }

    public function generateCode(Request $request, BettingSlip $bettingSlip): JsonResponse
    {
        if ($bettingSlip->user_id !== null && $bettingSlip->user_id !== $request->user()->id) {
            abort(403);
        }

        try {
            $this->authorizeOwner($request, $bettingSlip);
            $result = $this->slips->generateCode($bettingSlip);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        }

        return response()->json([
            'data' => $this->payload(
                $bettingSlip->fresh(['bookmaker', 'selections.fixture', 'selections.prediction.result', 'bookingCodes']),
            ),
            'result' => $result->toArray(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(BettingSlip $slip): array
    {
        $selections = $slip->selections;
        $slip->loadMissing(['selections.fixture', 'selections.prediction.result']);
        $probability = $selections->isEmpty()
            ? 0.0
            : $selections->reduce(
                fn (float $carry, $selection): float => $carry * ((float) $selection->probability / 100),
                1.0,
            ) * 100;
        $stake = (float) data_get($slip->meta, 'stake', 0);
        $codeStatus = $slip->code_status ?? BookingCodeStatus::Unavailable;

        return [
            'id' => $slip->id,
            'uuid' => $slip->uuid,
            'share_token' => $slip->share_token,
            'share_url' => route('slips.show', $slip->share_token),
            'status' => $slip->status?->value,
            'status_label' => $slip->status?->label(),
            'settled_at' => $slip->settled_at?->toIso8601String(),
            'kept' => $slip->isKept(),
            'kept_at' => data_get($slip->meta, 'kept_at'),
            'needs_celebration' => $slip->needsCelebration(),
            'is_won' => $slip->isWon(),
            'bookmaker' => $slip->bookmaker ? [
                'name' => $slip->bookmaker->name,
                'slug' => $slip->bookmaker->slug,
                'logo_url' => $slip->bookmaker->logo_url,
            ] : null,
            'selections_count' => $selections->count(),
            'selections' => $selections->map(fn ($selection): array => [
                'id' => $selection->id,
                'prediction_id' => $selection->prediction_id,
                'fixture_id' => $selection->fixture_id,
                'fixture' => $selection->home_team_name.' vs '.$selection->away_team_name,
                'home_team' => $selection->home_team_name,
                'away_team' => $selection->away_team_name,
                'league' => $selection->league_name,
                'market' => $selection->market_name,
                'outcome' => $selection->outcome_label,
                'probability' => (float) $selection->probability,
                'result' => $selection->prediction?->result?->status?->value,
                'result_label' => $selection->prediction?->result?->status?->label(),
                'home_score' => $selection->fixture?->home_score,
                'away_score' => $selection->fixture?->away_score,
                'fixture_status' => $selection->fixture?->status?->value,
                'fixture_status_label' => $selection->fixture?->status?->label(),
                'result_url' => $selection->fixture?->status?->isFinished()
                    ? route('results.show', $selection->fixture)
                    : null,
                'odds' => $selection->odds !== null ? (float) $selection->odds : null,
                'kickoff_at' => $selection->kickoff_at?->toIso8601String(),
            ])->values(),
            'stake' => $stake,
            'combined_probability' => round($probability, 4),
            'fair_odds' => $probability > 0 ? round(100 / $probability, 2) : null,
            'total_odds' => $slip->total_odds !== null ? (float) $slip->total_odds : null,
            'potential_return' => $stake > 0 && $slip->total_odds !== null
                ? round($stake * (float) $slip->total_odds, 2)
                : ($stake > 0 && $probability > 0
                    ? round($stake * (100 / $probability), 2)
                    : null),
            'code' => $codeStatus->isConfirmed() ? $slip->code : null,
            'code_status' => $codeStatus->value,
            'code_label' => $codeStatus->label(),
            'code_message' => data_get($slip->meta, 'booking_message'),
            'manual_instructions' => data_get($slip->meta, 'manual_instructions'),
            'expires_at' => $slip->expires_at?->toIso8601String(),
            'created_at' => $slip->created_at?->toIso8601String(),
        ];
    }
}
