<?php

namespace App\Services\Bookmakers;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BookmakerIntegration;
use App\Models\SportsApiLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

abstract class ConfigurableBookmakerDriver implements BookmakerDriver
{
    /**
     * Translate platform market labels into bookmaker-facing selection codes.
     *
     * @return array<string, string>
     */
    abstract protected function marketCodeMap(): array;

    abstract protected function defaultInstructions(BookmakerIntegration $integration): string;

    public function supportsDirectBooking(BookmakerIntegration $integration): bool
    {
        return $integration->supportsAuthorisedBooking();
    }

    public function supportsSlip(BettingSlip $slip): bool
    {
        return true;
    }

    public function createBooking(BettingSlip $slip, BookmakerIntegration $integration): BookingResult
    {
        $payload = $this->buildPayload($slip, $integration);

        if (! $this->supportsDirectBooking($integration)) {
            return BookingResult::manual($this->manualInstructions($integration), $payload);
        }

        $path = $integration->configuration['booking_path'] ?? '/booking-codes';
        $started = microtime(true);
        $responsePayload = [];
        $statusCode = null;

        try {
            $response = Http::baseUrl(rtrim((string) $integration->api_base_url, '/'))
                ->withHeaders([
                    'X-API-Key' => (string) $integration->api_key,
                    'X-API-Secret' => (string) $integration->api_secret,
                ])
                ->acceptJson()
                ->connectTimeout(4)
                ->timeout(8)
                ->post($path, $payload);

            $statusCode = $response->status();
            $responsePayload = $response->json() ?? [];

            SportsApiLog::create([
                'provider' => 'bookmaker:'.$this->slug(),
                'endpoint' => $path,
                'method' => 'POST',
                'status_code' => $statusCode,
                'success' => $response->successful(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'request_payload' => $this->redact($payload),
                'response_excerpt' => Str::limit($response->body(), 1500),
            ]);

            if (! $response->successful()) {
                return BookingResult::failed(
                    'The bookmaker API rejected the booking request. No code was created.',
                    $payload,
                    $this->redact($responsePayload),
                );
            }
        } catch (Throwable $exception) {
            Log::warning('Bookmaker booking request failed', ['driver' => $this->slug(), 'error' => $exception->getMessage()]);

            return BookingResult::failed(
                'The bookmaker API could not be reached. No code was created.',
                $payload,
            );
        }

        $code = $this->extractCode($responsePayload, $integration);

        if (blank($code)) {
            return BookingResult::failed(
                'The bookmaker response did not contain a confirmed booking code. Nothing was generated.',
                $payload,
                $this->redact($responsePayload),
            );
        }

        $status = $this->extractStatus($responsePayload);

        return new BookingResult(
            status: $status,
            code: $code,
            message: $status === BookingCodeStatus::Confirmed
                ? 'Booking code confirmed by '.$integration->name.'.'
                : 'The bookmaker acknowledged the request but has not confirmed the code yet.',
            requestPayload: $payload,
            responsePayload: $this->redact($responsePayload),
            expiresAt: now()->addHours(24),
        );
    }

    public function buildPayload(BettingSlip $slip, BookmakerIntegration $integration): array
    {
        $slip->loadMissing(['selections', 'bookmaker']);
        $map = $this->marketCodeMap();

        return [
            'bookmaker' => $this->slug(),
            'client_reference' => $slip->uuid,
            'currency' => config('app.currency', 'NGN'),
            'selections' => $slip->selections->map(function ($selection) use ($map): array {
                $marketLabel = $selection->market_name;
                $outcomeLabel = $selection->outcome_label;
                $translated = $map[$marketLabel][$outcomeLabel] ?? null;

                return [
                    'fixture_reference' => 'PREDIT-'.$selection->fixture_id,
                    'event' => $selection->home_team_name.' vs '.$selection->away_team_name,
                    'kickoff_at' => $selection->kickoff_at?->toIso8601String(),
                    'market' => $marketLabel,
                    'selection' => $outcomeLabel,
                    'bookmaker_selection_code' => $translated,
                    'probability' => (float) $selection->probability,
                ];
            })->all(),
        ];
    }

    public function manualInstructions(BookmakerIntegration $integration): string
    {
        $configured = $integration->configuration['manual_instructions'] ?? null;

        return $configured ?: $this->defaultInstructions($integration);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function extractCode(array $response, BookmakerIntegration $integration): ?string
    {
        $path = $integration->configuration['code_path'] ?? 'data.booking_code';
        $value = data_get($response, $path);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function extractStatus(array $response): BookingCodeStatus
    {
        $status = strtolower((string) (data_get($response, 'status') ?? data_get($response, 'data.status') ?? 'confirmed'));

        return in_array($status, ['pending', 'processing', 'accepted'], true)
            ? BookingCodeStatus::Pending
            : BookingCodeStatus::Confirmed;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function redact(array $payload): array
    {
        return collect($payload)->map(function (mixed $value): mixed {
            if (is_array($value)) {
                return $this->redact($value);
            }

            return $value;
        })->except(['api_key', 'api_secret', 'authorization'])->all();
    }
}
