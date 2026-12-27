<?php

namespace App\Http\Controllers;

use App\Models\BettingSlip;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserSlipController extends Controller
{
    public function index(Request $request): View
    {
        $slips = BettingSlip::query()
            ->with(['bookmaker', 'selections.fixture', 'selections.prediction.result'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return view('dashboard.slips', ['slips' => $slips]);
    }
}
