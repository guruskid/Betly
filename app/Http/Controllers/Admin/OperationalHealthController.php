<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\OperationalHealthService;
use Illuminate\View\View;

class OperationalHealthController extends Controller
{
    public function __invoke(OperationalHealthService $health): View
    {
        return view('admin.operational-health', ['health' => $health->status()]);
    }
}
