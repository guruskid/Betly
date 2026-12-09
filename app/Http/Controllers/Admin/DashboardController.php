<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BettingSlip;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\SportsApiLog;
use App\Models\User;
use App\Services\Prediction\PredictionAnalyticsService;
use App\Services\Prediction\PredictionService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(PredictionAnalyticsService $analytics, PredictionService $predictions): View
    {
        $engine = $predictions->engineHealth();

        return view('admin.dashboard', [
            'overview' => $analytics->overview(),
            'counts' => [
                'users' => User::count(),
                'fixtures' => Fixture::count(),
                'upcoming' => Fixture::upcoming()->count(),
                'predictions' => Prediction::count(),
                'slips' => BettingSlip::count(),
                'confirmed_codes' => BettingSlip::whereNotNull('code')->count(),
            ],
            'byMarket' => $analytics->byMarket()->take(8),
            'timeline' => $analytics->timeline('daily'),
            'recentUsers' => User::with('role')->latest()->limit(5)->get(),
            'recentLogs' => SportsApiLog::latest('created_at')->limit(6)->get(),
            'engine' => $engine,
        ]);
    }
}
