<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Prediction\PredictionAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccuracyController extends Controller
{
    public function __invoke(Request $request, PredictionAnalyticsService $analytics): View
    {
        $period = $request->validate(['period' => ['nullable', 'in:daily,weekly,monthly']])['period'] ?? 'daily';

        return view('admin.accuracy', [
            'overview' => $analytics->overview(),
            'byMarket' => $analytics->byMarket(),
            'byLeague' => $analytics->byLeague(),
            'byConfidence' => $analytics->byConfidence(),
            'timeline' => $analytics->timeline($period),
            'scoring' => $analytics->scoring(),
            'calibration' => $analytics->calibration(),
            'byModelVersion' => $analytics->byModelVersion(),
            'period' => $period,
        ]);
    }
}
