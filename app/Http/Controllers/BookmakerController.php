<?php

namespace App\Http\Controllers;

use App\Models\BookmakerIntegration;
use App\Services\Bookmakers\BookmakerManager;
use Illuminate\View\View;

class BookmakerController extends Controller
{
    public function index(BookmakerManager $bookmakers): View
    {
        $integrations = BookmakerIntegration::orderBy('name')->get();

        return view('bookmakers.index', [
            'integrations' => $integrations,
            'instructions' => $integrations->mapWithKeys(fn (BookmakerIntegration $integration): array => [
                $integration->slug => $bookmakers->driver($integration)->manualInstructions($integration),
            ]),
            'direct' => $integrations->mapWithKeys(fn (BookmakerIntegration $integration): array => [
                $integration->slug => $bookmakers->driver($integration)->supportsDirectBooking($integration),
            ]),
        ]);
    }
}
