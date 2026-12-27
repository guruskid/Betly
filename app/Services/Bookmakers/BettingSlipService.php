<?php

namespace App\Services\Bookmakers;

use App\Enums\BettingSlipStatus;
use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Models\BookmakerBookingCode;
use App\Models\BookmakerIntegration;
use App\Models\Prediction;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\IdempotencyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BettingSlipService
{
    /**
     * SportyBet's public booking feed reaches 45 days ahead; beyond that no
     * bookmaker lists fixtures yet, so only a manual transfer list is possible.
     */
    public const BOOKMAKER_LISTING_WINDOW_DAYS = 45;

    public function __construct(
        private readonly BookmakerManager $bookmakers,
        private readonly PlanAccessService $access,
        private readonly IdempotencyService $idempotency,
    ) {}

    /**
     * @param  array<int, int|string>  $predictionIds
     */
    public function create(?User $user, string $bookmakerSlug, array $predictionIds): BettingSlip
    {
        $bookmaker = BookmakerIntegration::where('slug', $bookmakerSlug)->where('is_enabled', true)->first();

        if (! $bookmaker) {
            throw ValidationException::withMessages(['bookmaker' => 'The selected bookmaker is unavailable.']);
        }

        $ids = collect($predictionIds)->map(fn ($id): int => (int) $id)->unique()->values();

        $maxSelections = $this->access->maxBuilderSelections($user);

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages(['selections' => 'Choose at least one prediction.']);
        }

        if ($ids->count() > $maxSelections) {
            throw ValidationException::withMessages(['selections' => 'Your current plan does not allow that many selections. Upgrade your plan to continue.']);
        }

        $predictions = Prediction::query()
            ->with(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market'])
            ->whereIn('id', $ids)
            ->get();

        if ($predictions->count() !== $ids->count()) {
            throw ValidationException::withMessages(['selections' => 'One or more predictions are no longer available.']);
        }

        if ($predictions->pluck('fixture_id')->unique()->count() !== $predictions->count()) {
            throw ValidationException::withMessages(['selections' => 'A bookmaker accumulator cannot contain two markets from the same match.']);
        }

        foreach ($predictions as $prediction) {
            if ($prediction->isLocked() || ! $prediction->fixture->isPredictionOpen()) {
                throw ValidationException::withMessages(['selections' => "{$prediction->fixture->fixtureLabel()} is closed for predictions."]);
            }

            if (! $this->access->canAccessMarket($prediction->market->code, $user)) {
                throw ValidationException::withMessages(['selections' => "{$prediction->market->name} requires a Pro plan."]);
            }
        }

        return DB::transaction(function () use ($user, $bookmaker, $predictions): BettingSlip {
            $odds = $predictions->pluck('odds');
            $totalOdds = $odds->every(fn ($odd): bool => $odd !== null)
                ? round((float) $odds->reduce(fn ($carry, $odd) => $carry * (float) $odd, 1), 3)
                : null;

            $slip = BettingSlip::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user?->id,
                'bookmaker_integration_id' => $bookmaker->id,
                'status' => BettingSlipStatus::Draft,
                'code_status' => BookingCodeStatus::Unavailable,
                'selections_count' => $predictions->count(),
                'total_odds' => $totalOdds,
                'share_token' => Str::random(48),
                'meta' => [
                    'created_from' => 'prediction_builder',
                    'disclaimer' => 'AI probabilities are estimates, not guarantees.',
                ],
            ]);

            foreach ($predictions->values() as $index => $prediction) {
                $fixture = $prediction->fixture;
                $slip->selections()->create([
                    'prediction_id' => $prediction->id,
                    'fixture_id' => $fixture->id,
                    'home_team_name' => $fixture->homeTeam->name,
                    'away_team_name' => $fixture->awayTeam->name,
                    'league_name' => $fixture->league->name,
                    'market_name' => $prediction->market->name,
                    'outcome_label' => $prediction->outcome_label,
                    'probability' => $prediction->probability,
                    'odds' => $prediction->odds,
                    'kickoff_at' => $fixture->kickoff_at,
                    'sort_order' => $index,
                ]);
            }

            return $slip->load(['selections', 'bookmaker']);
        });
    }

    public function generateCode(BettingSlip $slip): BookingResult
    {
        $slip->loadMissing(['selections', 'bookmaker']);

        if (! $slip->bookmaker || ! $slip->bookmaker->is_enabled) {
            throw ValidationException::withMessages(['bookmaker' => 'This bookmaker integration is disabled.']);
        }

        if ($slip->hasConfirmedCode()) {
            return new BookingResult(
                BookingCodeStatus::Confirmed,
                $slip->code,
                'This slip already has a bookmaker-confirmed code.',
            );
        }

        if ($slip->selections->isEmpty()) {
            throw ValidationException::withMessages(['selections' => 'This slip has no selections.']);
        }

        $started = $slip->selections->filter(
            fn ($selection): bool => $selection->kickoff_at !== null && $selection->kickoff_at->isPast(),
        );

        if ($started->isNotEmpty()) {
            $matches = $started
                ->map(fn ($selection): string => $selection->home_team_name.' vs '.$selection->away_team_name)
                ->implode(', ');

            return BookingResult::failed(
                'These selections have already kicked off, so the bookmaker no longer lists them: '.$matches.'. '
                .'Remove them from the slip and try again. Nothing was created.',
            );
        }

        if (! $this->access->hasPremium($slip->user)) {
            $message = 'A Pro plan is required to request a bookmaker code automatically. '
                .'Upgrade to Pro and Betly will generate and verify the code for this slip.';

            $slip->update([
                'status' => BettingSlipStatus::Unsupported,
                'code_status' => BookingCodeStatus::Manual,
                'code_generated_at' => now(),
                'meta' => array_merge($slip->meta ?? [], [
                    'booking_message' => $message,
                    'manual_instructions' => 'Upgrade to Pro to request the bookmaker code automatically.',
                    'plan_gate' => 'pro_required',
                ]),
            ]);

            return new BookingResult(BookingCodeStatus::Manual, null, $message);
        }

        try {
            $execution = $this->idempotency->execute(
                'bookmaker:generate-code',
                $slip->uuid,
                ['slip_id' => $slip->id, 'bookmaker_id' => $slip->bookmaker->id],
                fn (): array => $this->generateCodeOnce($slip)->toArray(),
            );

            // Older attempts stored their failed result. Do not let that stale
            // result block a retry after the bookmaker opens the market.
            if ($execution['replayed']
                && (($execution['value']['status'] ?? null) !== BookingCodeStatus::Confirmed->value)) {
                $this->idempotency->forget('bookmaker:generate-code', $slip->uuid);

                $execution = $this->idempotency->execute(
                    'bookmaker:generate-code',
                    $slip->uuid,
                    ['slip_id' => $slip->id, 'bookmaker_id' => $slip->bookmaker->id],
                    fn (): array => $this->generateCodeOnce($slip)->toArray(),
                );
            }
        } catch (Throwable $exception) {
            try {
                report($exception);
            } catch (Throwable) {
                // Logging must never prevent a saved slip from returning a
                // clear status to the user.
            }

            $this->idempotency->forget('bookmaker:generate-code', $slip->uuid);

            $message = 'Your slip was saved, but automatic code generation did not finish. '
                .'Open the slip and try generating the code again. Nothing was created at the bookmaker.';

            $slip->update([
                'status' => BettingSlipStatus::Failed,
                'code_status' => BookingCodeStatus::Failed,
                'code_generated_at' => now(),
                'meta' => array_merge($slip->meta ?? [], [
                    'booking_message' => $message,
                    'code_attempted_at' => now()->toIso8601String(),
                ]),
            ]);

            return new BookingResult(BookingCodeStatus::Failed, null, $message);
        }

        /** @var array<string, mixed> $data */
        $data = $execution['value'];

        // A failed or manual attempt must not be replayed forever. The user can
        // retry after the bookmaker opens the market or after odds refresh.
        if (($data['status'] ?? null) !== BookingCodeStatus::Confirmed->value) {
            $this->idempotency->forget('bookmaker:generate-code', $slip->uuid);
        }

        return new BookingResult(
            BookingCodeStatus::from((string) $data['status']),
            isset($data['code']) ? (string) $data['code'] : null,
            (string) $data['message'],
            expiresAt: isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : null,
        );
    }

    /**
     * Human-readable selection list for manual transfer to a bookmaker.
     */
    public function selectionText(BettingSlip $slip): string
    {
        $slip->loadMissing('selections');

        $lines = $slip->selections->values()->map(fn ($selection, int $index): string => sprintf(
            '%d. %s vs %s — %s: %s (AI %s%%)',
            $index + 1,
            $selection->home_team_name,
            $selection->away_team_name,
            $selection->market_name,
            $selection->outcome_label,
            number_format((float) $selection->probability, 1),
        ))->all();

        return implode("\n", $lines);
    }

    private function generateCodeOnce(BettingSlip $slip): BookingResult
    {
        $driver = $this->bookmakers->driver($slip->bookmaker);

        // A market the bookmaker does not list directly is an honest manual
        // transfer fallback, not a failed slip. Never contact the bookmaker for
        // a coupon it cannot generate, and never tell the user to remove picks
        // that are already saved on their slip.
        $futureSelections = $this->futureSelections($slip);

        if ($futureSelections !== []) {
            $result = BookingResult::manual($this->futureListingMessage($slip, $futureSelections));
        } elseif (! $driver->supportsSlip($slip)) {
            $result = BookingResult::manual($this->manualFallbackMessage($slip));
        } else {
            $result = $driver->createBooking($slip, $slip->bookmaker);

            if ($result->status === BookingCodeStatus::Failed && $this->isBookmakerListingFailure($result->message)) {
                $result = BookingResult::manual($this->listingFailureFallbackMessage($result->message));
            }
        }

        $status = match ($result->status) {
            BookingCodeStatus::Confirmed => BettingSlipStatus::Confirmed,
            BookingCodeStatus::Pending => BettingSlipStatus::Pending,
            BookingCodeStatus::Failed => BettingSlipStatus::Failed,
            default => BettingSlipStatus::Unsupported,
        };

        $slip->update([
            'status' => $status,
            'code' => $result->isConfirmed() ? $result->code : null,
            'code_status' => $result->status,
            'code_generated_at' => now(),
            'expires_at' => $result->expiresAt,
            'meta' => array_merge($slip->meta ?? [], [
                'booking_message' => $result->message,
                'manual_instructions' => $driver->manualInstructions($slip->bookmaker),
                'code_attempted_at' => now()->toIso8601String(),
                'direct_api_configured' => $driver->supportsDirectBooking($slip->bookmaker),
            ]),
        ]);

        if ($result->isConfirmed() && $result->code) {
            BookmakerBookingCode::firstOrCreate(
                ['betting_slip_id' => $slip->id],
                [
                    'bookmaker_integration_id' => $slip->bookmaker->id,
                    'code' => $result->code,
                    'status' => BookingCodeStatus::Confirmed,
                    'request_payload' => $result->requestPayload,
                    'response_payload' => $result->responsePayload,
                    'generated_at' => now(),
                    'expires_at' => $result->expiresAt,
                ],
            );
        }

        return $result;
    }

    /**
     * Matches outside the bookmaker's listing window, formatted for a message.
     *
     * @return array<int, string>
     */
    private function futureSelections(BettingSlip $slip): array
    {
        $slip->loadMissing('selections');
        $cutoff = now()->addDays(self::BOOKMAKER_LISTING_WINDOW_DAYS);

        return $slip->selections
            ->filter(fn (BettingSlipSelection $selection): bool => $selection->kickoff_at !== null
                && $selection->kickoff_at->gt($cutoff))
            ->map(fn (BettingSlipSelection $selection): string => $selection->home_team_name
                .' vs '.$selection->away_team_name
                .' ('.$selection->kickoff_at->format('j M Y').')')
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $fixtures
     */
    private function futureListingMessage(BettingSlip $slip, array $fixtures): string
    {
        $bookmakerName = $slip->bookmaker?->name ?? 'The bookmaker';

        return $bookmakerName.' has not listed these matches yet because they are more than '
            .self::BOOKMAKER_LISTING_WINDOW_DAYS.' days away: '.implode(', ', $fixtures).'. '
            .'Bookmakers open these markets closer to kick-off — try generating the automatic code again nearer match day. '
            .'No code was fabricated.';
    }

    private function isBookmakerListingFailure(string $message): bool
    {
        $message = strtolower($message);

        return str_contains($message, 'does not currently list')
            || str_contains($message, 'does not currently have')
            || str_contains($message, 'is not offering')
            || str_contains($message, 'is not listing')
            || str_contains($message, 'does not list')
            || str_contains($message, 'no longer offering');
    }

    private function listingFailureFallbackMessage(string $message): string
    {
        $message = trim((string) preg_replace('/\s*Nothing was created\.?\s*$/i', '', $message));
        $message = rtrim($message);

        if ($message !== '' && ! str_ends_with($message, '.')) {
            $message .= '.';
        }

        return $message.' Remove any unlisted selection to request an automatic code for the rest, '
            .'or try generating the code again closer to kick-off if the bookmaker lists the fixture. '
            .'No direct code was generated or invented.';
    }

    private function manualFallbackMessage(BettingSlip $slip): string
    {
        $bookmakerName = $slip->bookmaker?->name ?? 'This bookmaker';
        $unsupported = $this->unsupportedMarketNames($slip);
        $labels = $unsupported !== [] ? implode(', ', $unsupported) : 'one or more selections';
        $alternatives = [];

        foreach ($this->bookmakers->enabled() as $alternative) {
            if ($alternative->id === $slip->bookmaker_id
                || $alternative->driver === $slip->bookmaker?->driver) {
                continue;
            }

            $altDriver = $this->bookmakers->driver($alternative);

            if ($altDriver->supportsDirectBooking($alternative) && $altDriver->supportsSlip($slip)) {
                $alternatives[] = $alternative->name;
            }
        }

        $message = $bookmakerName.' does not offer a direct booking code for: '.$labels.'. ';

        if ($alternatives !== []) {
            $message .= implode(' or ', $alternatives)
                .' can create a direct code for this slip. Remove the unsupported market or switch bookmaker. ';
        } else {
            $message .= 'No enabled bookmaker offers an automatic code for this selection. ';
        }

        return $message.'No direct code was generated or invented.';
    }

    /**
     * @return array<int, string>
     */
    private function unsupportedMarketNames(BettingSlip $slip): array
    {
        $slip->loadMissing(['selections.prediction.market', 'selections.fixture']);

        $supported = $this->bookmakers->supportedMarketCodes($slip->bookmaker);
        $slug = (string) ($slip->bookmaker?->driver ?? '');

        return $slip->selections
            ->filter(function (BettingSlipSelection $selection) use ($supported, $slug): bool {
                $prediction = $selection->prediction;
                $code = $prediction?->market?->code;

                if ($code === null || ! in_array($code, $supported, true)) {
                    return true;
                }

                if ($selection->fixture !== null
                    && MarketAvailability::supportsSelection(
                        $selection->fixture,
                        $slug,
                        $code,
                        $prediction?->outcome_code,
                        $prediction?->line,
                    ) === false) {
                    return true;
                }

                return false;
            })
            ->map(fn (BettingSlipSelection $selection): string => (string) ($selection->market_name ?: $selection->prediction?->market?->name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
