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

    public function show(BettingSlip $bettingSlip): View
    {
        $bettingSlip->load(['selections.fixture', 'bookmaker', 'bookingCodes']);

        return view('slips.show', [
            'slip' => $bettingSlip,
            'selectionText' => $this->slips->selectionText($bettingSlip),
            'responsibleNotice' => SystemSetting::get('responsible_gambling.notice'),
        ]);
    }

    public function generateCode(Request $request, BettingSlip $bettingSlip): RedirectResponse
    {
        if ($bettingSlip->user_id !== null && $request->user()?->id !== $bettingSlip->user_id && ! $request->user()?->isAdmin()) {
            abort(403);
        }

        $result = $this->slips->generateCode($bettingSlip);

        $level = $result->isConfirmed() ? 'success' : ($result->status->value === 'failed' ? 'error' : 'warning');

        return redirect()->route('slips.show', $bettingSlip->share_token)
            ->with($level, $result->message);
    }

    public function selections(BettingSlip $bettingSlip): Response
    {
        $bettingSlip->loadMissing('selections');
        $text = $this->slips->selectionText($bettingSlip);

        return response($text, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="betly-slip-'.$bettingSlip->id.'.txt"',
        ]);
    }

    public function copyPayload(BettingSlip $bettingSlip): JsonResponse
    {
        $bettingSlip->loadMissing(['selections', 'bookmaker']);

        return response()->json([
            'bookmaker' => $bettingSlip->bookmaker?->name,
            'selections' => $this->slips->selectionText($bettingSlip),
            'share_url' => route('slips.show', $bettingSlip->share_token),
        ]);
    }
}
