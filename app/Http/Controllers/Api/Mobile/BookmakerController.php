<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\BookmakerIntegration;
use Illuminate\Http\JsonResponse;

class BookmakerController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $bookmakers = BookmakerIntegration::query()
            ->where('is_enabled', true)
            ->orderBy('name')
            ->get()
            ->map(fn (BookmakerIntegration $bookmaker): array => [
                'name' => $bookmaker->name,
                'slug' => $bookmaker->slug,
                'logo_url' => $bookmaker->logo_url,
                'website_url' => $bookmaker->website_url,
                'supports_direct_booking' => $bookmaker->supports_direct_booking,
                'manual_instructions' => data_get(
                    $bookmaker->configuration,
                    'manual_instructions',
                    'Copy the selections into the bookmaker app and request a code there.',
                ),
            ])
            ->values();

        return response()->json(['data' => $bookmakers]);
    }
}
