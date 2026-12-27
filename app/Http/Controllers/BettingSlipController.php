<?php

namespace App\Http\Controllers;

use App\Enums\BettingSlipStatus;
use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Models\BookmakerIntegration;
use App\Models\SystemSetting;
use App\Services\Bookmakers\BettingSlipService;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\Bookmakers\MarketAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BettingSlipController extends Controller
{
    public function __construct(private readonly BettingSlipService $slips) {}

    public function show(Request $request, BettingSlip $bettingSlip): View
    {
        $this->authorizeAccess($request, $bettingSlip);
        $bettingSlip->load([
            'selections.fixture',
            'selections.prediction.market',
            'selections.prediction.result',
            'bookmaker',
            'bookingCodes',
        ]);

        return view('slips.show', [
            'slip' => $bettingSlip,
            'selectionText' => $this->slips->selectionText($bettingSlip),
            'bookmakerOptions' => $this->bookmakerOptions($bettingSlip),
            'responsibleNotice' => SystemSetting::get('responsible_gambling.notice'),
        ]);
    }

    public function changeBookmaker(Request $request, BettingSlip $bettingSlip): RedirectResponse
    {
        $this->authorizeAccess($request, $bettingSlip);

        $validated = $request->validate([
            'bookmaker' => ['required', 'string', 'exists:bookmaker_integrations,slug'],
        ]);

        $integration = BookmakerIntegration::where('slug', $validated['bookmaker'])
            ->where('is_enabled', true)
            ->firstOrFail();

        if ($bettingSlip->bookmaker_integration_id === $integration->id) {
            return back()->with('info', $bettingSlip->bookmaker?->name.' is already selected.');
        }

        $predictionIds = $bettingSlip->selections()
            ->pluck('prediction_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($predictionIds === []) {
            return back()->with('error', 'This slip has no prediction selections to move to another bookmaker.');
        }

        try {
            $newSlip = $this->slips->create(
                $bettingSlip->user,
                $integration->slug,
                $predictionIds,
            );
        } catch (ValidationException $exception) {
            return back()->with(
                'error',
                (string) (collect($exception->errors())->flatten()->first()
                    ?? 'This slip could not be moved to that bookmaker.'),
            );
        }

        if ($newSlip->user_id === null) {
            $guestSlips = (array) $request->session()->get('guest_slips', []);
            $guestSlips[] = $newSlip->id;
            $request->session()->put('guest_slips', array_values(array_unique(array_map('intval', $guestSlips))));
        }

        $result = $this->slips->generateCode($newSlip);
        $level = $result->isConfirmed() ? 'success' : ($result->status->value === 'failed' ? 'error' : 'warning');

        return redirect()->route('slips.show', $newSlip->share_token)
            ->with($level, $result->message);
    }

    public function removeSelection(
        Request $request,
        BettingSlip $bettingSlip,
        BettingSlipSelection $selection,
    ): RedirectResponse {
        $this->authorizeAccess($request, $bettingSlip);
        abort_unless((int) $selection->betting_slip_id === (int) $bettingSlip->id, 404);

        if ($bettingSlip->hasConfirmedCode()) {
            return back()->with('error', 'Confirmed slips cannot be edited. Create a new slip with Change bookmaker instead.');
        }

        $selection->delete();
        $remaining = $bettingSlip->selections()->get();

        if ($remaining->isEmpty()) {
            $bettingSlip->bookingCodes()->delete();
            $bettingSlip->delete();

            return redirect()->route('builder.index')
                ->with('info', 'Selection removed. Add picks to create a new slip.');
        }

        $odds = $remaining->pluck('odds');
        $totalOdds = $odds->every(fn ($odd): bool => $odd !== null)
            ? round((float) $odds->reduce(fn ($carry, $odd) => $carry * (float) $odd, 1), 3)
            : null;

        $bettingSlip->forceFill([
            'selections_count' => $remaining->count(),
            'total_odds' => $totalOdds,
            'status' => BettingSlipStatus::Draft,
            'code' => null,
            'code_status' => BookingCodeStatus::Unavailable,
            'expires_at' => null,
            'meta' => array_merge($bettingSlip->meta ?? [], [
                'booking_message' => null,
            ]),
        ])->save();

        return redirect()->route('slips.show', $bettingSlip->share_token)
            ->with('success', 'Selection removed. Generate a code or switch to a direct-code bookmaker.');
    }

    public function keep(Request $request, BettingSlip $bettingSlip): RedirectResponse
    {
        $this->authorizeAccess($request, $bettingSlip);
        $bettingSlip->markKept();

        return back()->with('success', 'Slip kept. It will stay in your account until you delete it.');
    }

    public function celebrate(Request $request, BettingSlip $bettingSlip): JsonResponse|RedirectResponse
    {
        $this->authorizeAccess($request, $bettingSlip);
        $bettingSlip->markCelebrated();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back();
    }

    public function destroy(Request $request, BettingSlip $bettingSlip): RedirectResponse
    {
        $this->authorizeAccess($request, $bettingSlip);
        $isGuest = $bettingSlip->user_id === null;
        $bettingSlip->bookingCodes()->delete();
        $bettingSlip->selections()->delete();
        $bettingSlip->delete();

        if ($isGuest) {
            $guestSlips = array_values(array_filter(
                array_map('intval', (array) $request->session()->get('guest_slips', [])),
                fn (int $id): bool => $id !== $bettingSlip->id,
            ));
            $request->session()->put('guest_slips', $guestSlips);

            return redirect()->route('builder.index')->with('success', 'Slip deleted.');
        }

        return redirect()->route('dashboard.slips')->with('success', 'Slip deleted.');
    }

    public function generateCode(Request $request, BettingSlip $bettingSlip): RedirectResponse
    {
        $this->authorizeAccess($request, $bettingSlip);

        $result = $this->slips->generateCode($bettingSlip);

        $level = $result->isConfirmed() ? 'success' : ($result->status->value === 'failed' ? 'error' : 'warning');

        return redirect()->route('slips.show', $bettingSlip->share_token)
            ->with($level, $result->message);
    }

    public function selections(Request $request, BettingSlip $bettingSlip): Response
    {
        $this->authorizeAccess($request, $bettingSlip);
        $bettingSlip->loadMissing('selections');
        $text = $this->slips->selectionText($bettingSlip);

        return response($text, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="betly-slip-'.$bettingSlip->id.'.txt"',
        ]);
    }

    public function copyPayload(Request $request, BettingSlip $bettingSlip): JsonResponse
    {
        $this->authorizeAccess($request, $bettingSlip);
        $bettingSlip->loadMissing(['selections', 'bookmaker']);

        return response()->json([
            'bookmaker' => $bettingSlip->bookmaker?->name,
            'selections' => $this->slips->selectionText($bettingSlip),
            'share_url' => route('slips.show', $bettingSlip->share_token),
        ]);
    }

    /**
     * Direct-code bookmaker choices for the change-bookmaker control.
     *
     * @return array<int, array{id:int, name:string, slug:string, logo_url:?string, direct:bool, current:bool}>
     */
    private function bookmakerOptions(BettingSlip $slip): array
    {
        $manager = app(BookmakerManager::class);
        $hasFutureSelections = $slip->selections->contains(
            fn ($selection): bool => $selection->kickoff_at !== null
                && $selection->kickoff_at->gt(now()->addDays(BettingSlipService::BOOKMAKER_LISTING_WINDOW_DAYS)),
        );
        $hasSampleLegs = $slip->selections->contains(
            fn ($selection): bool => $selection->fixture?->isSample() ?? false,
        );

        return BookmakerIntegration::query()
            ->where('is_enabled', true)
            ->orderBy('name')
            ->get()
            ->map(function (BookmakerIntegration $integration) use ($slip, $manager, $hasFutureSelections, $hasSampleLegs): array {
                $driver = $manager->driver($integration);
                $direct = $driver->supportsDirectBooking($integration)
                    && $driver->supportsSlip($slip)
                    && ! $hasFutureSelections
                    && ! $hasSampleLegs;

                if ($direct) {
                    $direct = $slip->selections->every(function ($selection) use ($integration): bool {
                        $fixture = $selection->fixture;
                        $prediction = $selection->prediction;
                        $marketCode = $prediction?->market?->code;

                        if (! $fixture || ! $marketCode) {
                            return true;
                        }

                        return MarketAvailability::supportsSelection(
                            $fixture,
                            $integration->slug,
                            $marketCode,
                            $prediction?->outcome_code,
                            $prediction?->line,
                        ) !== false;
                    });
                }

                return [
                    'id' => $integration->id,
                    'name' => $integration->name,
                    'slug' => $integration->slug,
                    'logo_url' => $integration->logo_url,
                    'direct' => $direct,
                    'current' => $integration->id === $slip->bookmaker_integration_id,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Slips are private. Owners and admins can open them; a guest slip is
     * readable only in the browser session that created it.
     */
    private function authorizeAccess(Request $request, BettingSlip $bettingSlip): void
    {
        if ($bettingSlip->user_id !== null) {
            abort_unless(
                $request->user()?->id === $bettingSlip->user_id || $request->user()?->isAdmin(),
                404,
            );

            return;
        }

        $guestSlips = (array) $request->session()->get('guest_slips', []);
        abort_unless(in_array($bettingSlip->id, array_map('intval', $guestSlips), true), 404);
    }
}
