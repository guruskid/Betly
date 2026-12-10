<?php

namespace App\Http\Controllers;

use App\Models\BettingSlip;
use App\Models\SystemSetting;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class BettingSlipController extends Controller
{
    public function __construct(private readonly BettingSlipService $slips) {}

    public function show(Request $request, BettingSlip $bettingSlip): View
    {
        $this->authorizeAccess($request, $bettingSlip);
        $bettingSlip->load(['selections.fixture', 'bookmaker', 'bookingCodes']);

        return view('slips.show', [
            'slip' => $bettingSlip,
            'selectionText' => $this->slips->selectionText($bettingSlip),
            'responsibleNotice' => SystemSetting::get('responsible_gambling.notice'),
        ]);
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
