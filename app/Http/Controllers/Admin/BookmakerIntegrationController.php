<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookmakerIntegration;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookmakerIntegrationController extends Controller
{
    public function index(): View
    {
        return view('admin.integrations.bookmakers', [
            'integrations' => BookmakerIntegration::orderBy('name')->get(),
        ]);
    }

    public function edit(BookmakerIntegration $bookmaker): View
    {
        return view('admin.integrations.bookmaker-form', ['bookmaker' => $bookmaker]);
    }

    public function update(Request $request, BookmakerIntegration $bookmaker, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'string', 'max:40', Rule::unique('bookmaker_integrations', 'slug')->ignore($bookmaker->id)],
            'website_url' => ['required', 'url', 'max:255'],
            'betting_url' => ['nullable', 'url', 'max:255'],
            'api_base_url' => ['nullable', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'api_secret' => ['nullable', 'string', 'max:500'],
            'booking_path' => ['nullable', 'string', 'max:100'],
            'code_path' => ['nullable', 'string', 'max:100'],
            'lookup_url' => ['nullable', 'string', 'max:500'],
            'lookup_selections_path' => ['nullable', 'string', 'max:100'],
            'lookup_headers' => ['nullable', 'string', 'max:2000'],
            'manual_instructions' => ['nullable', 'string', 'max:1000'],
            'is_enabled' => ['nullable', 'boolean'],
            'supports_direct_booking' => ['nullable', 'boolean'],
        ]);

        $configuration = array_filter([
            'booking_path' => $validated['booking_path'] ?? null,
            'code_path' => $validated['code_path'] ?? null,
            'lookup_url' => $validated['lookup_url'] ?? null,
            'lookup_selections_path' => $validated['lookup_selections_path'] ?? null,
            'lookup_headers' => $validated['lookup_headers'] ?? null,
            'manual_instructions' => $validated['manual_instructions'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $update = [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'website_url' => $validated['website_url'],
            'betting_url' => $validated['betting_url'] ?? null,
            'api_base_url' => $validated['api_base_url'] ?? null,
            'is_enabled' => $request->boolean('is_enabled'),
            'supports_direct_booking' => $request->boolean('supports_direct_booking'),
            'configuration' => $configuration,
        ];

        if (! empty($validated['api_key'])) {
            $update['api_key'] = $validated['api_key'];
        }
        if (! empty($validated['api_secret'])) {
            $update['api_secret'] = $validated['api_secret'];
        }

        $before = $audit->snapshot($bookmaker);
        $bookmaker->update($update);
        $audit->record('bookmaker.updated', $bookmaker, $before, $audit->snapshot($bookmaker), $request);

        return redirect()->route('admin.integrations.bookmakers')->with('success', 'Bookmaker integration updated.');
    }

    public function validateConfiguration(Request $request, BookmakerIntegration $bookmaker, AuditService $audit): RedirectResponse
    {
        $ready = $bookmaker->supportsAuthorisedBooking();
        $before = $audit->snapshot($bookmaker);
        $bookmaker->update([
            'last_tested_at' => now(),
            'last_test_status' => $ready ? 'ready' : 'manual_only',
        ]);
        $audit->record('bookmaker.validated', $bookmaker, $before, $audit->snapshot($bookmaker), $request);

        return back()->with(
            $ready ? 'success' : 'warning',
            $ready
                ? 'Configuration is complete for authorised direct booking. Codes are only displayed when the API confirms them.'
                : 'Direct booking is not active. Betly will provide a manual transfer fallback and will not fabricate codes.',
        );
    }
}
