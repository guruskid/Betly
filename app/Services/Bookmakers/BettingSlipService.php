<?php

namespace App\Services\Bookmakers;

use App\Enums\BettingSlipStatus;
use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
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

class BettingSlipService
{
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

        if ($ids->isEmpty() || $ids->count() > 20) {
            throw ValidationException::withMessages(['selections' => 'Choose between 1 and 20 predictions.']);
        }

        if ($ids->count() > $this->access->maxBuilderSelections($user)) {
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
            $message = 'A Pro plan is required to request a bookmaker code. '
                .'Copy the selections manually or upgrade to Pro for an automatic code.';

            $slip->update([
                'status' => BettingSlipStatus::Unsupported,
                'code_status' => BookingCodeStatus::Manual,
                'code_generated_at' => now(),
                'meta' => array_merge($slip->meta ?? [], [
                    'booking_message' => $message,
                    'manual_instructions' => 'Use the copied selections in the bookmaker app, or upgrade to Pro to request a code automatically.',
                    'plan_gate' => 'pro_required',
                ]),
            ]);

            return new BookingResult(BookingCodeStatus::Manual, null, $message);
        }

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
        $result = $driver->createBooking($slip, $slip->bookmaker);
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
}
