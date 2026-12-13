<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Services\Prediction\PredictionAnalyticsService;
use Illuminate\View\View;

class PageController extends Controller
{
    public function howItWorks(PredictionAnalyticsService $analytics): View
    {
        return view('pages.how-it-works', [
            'stats' => $analytics->platformStats(),
            'overview' => $analytics->overview(),
        ]);
    }

    public function responsibleGambling(): View
    {
        return view('pages.responsible-gambling', [
            'notice' => SystemSetting::get('responsible_gambling.notice'),
            'helpline' => SystemSetting::get('responsible_gambling.helpline'),
        ]);
    }

    public function privacy(): View
    {
        return view('pages.privacy', [
            'supportEmail' => config('betly.support_email'),
        ]);
    }

    public function terms(): View
    {
        return view('pages.terms', [
            'supportEmail' => config('betly.support_email'),
        ]);
    }

    public function support(): View
    {
        return view('pages.support', [
            'supportEmail' => config('betly.support_email'),
        ]);
    }
}
