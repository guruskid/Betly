<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlanAccessService;
use App\Services\Bookmakers\BookingCodeResolver;
use App\Services\Bookmakers\PredictionMatcher;
use App\Services\Mobile\MobileDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyzerController extends Controller
{
    public function __invoke(
        Request $request,
        BookingCodeResolver $resolver,
        PredictionMatcher $matcher,
        MobileDataService $mobile,
        PlanAccessService $access,
    ): JsonResponse {
        $user = $request->user();
        $analyzerAccess = $access->analyzerAccess($user);

        if (! $analyzerAccess['allowed'] && $analyzerAccess['can_start'] && $user) {
            $access->startAnalyzerTrial($user);
            $user->refresh();
            $analyzerAccess = $access->analyzerAccess($user);
        }

        if (! $analyzerAccess['allowed']) {
            $message = match ($analyzerAccess['reason']) {
                'verify_email' => 'Verify your email address to start the 3-day Analyzer trial.',
                'trial_expired' => 'Your 3-day Analyzer trial has ended. Upgrade to Pro to keep analysing codes.',
                'sign_in' => 'Sign in to start your 3-day Analyzer trial.',
                default => 'The Analyzer is available on Pro.',
            };

            return response()->json([
                'message' => $message,
                'error' => 'analyzer_trial_required',
                'reason' => $analyzerAccess['reason'],
                'upgrade_url' => $analyzerAccess['reason'] === 'trial_expired' ? route('pricing') : null,
            ], $analyzerAccess['reason'] === 'sign_in' ? 401 : 403);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:120'],
            'bookmaker' => [
                'nullable',
                'string',
                'max:40',
                Rule::exists('bookmaker_integrations', 'slug')
                    ->where(fn ($query) => $query->where('is_enabled', true)),
            ],
        ]);

        $code = $this->extractCode($validated['code']);
        $resolved = $resolver->resolve($code, $validated['bookmaker'] ?? null);

        if (! $resolved['found']) {
            return response()->json([
                'message' => $resolved['message'] ?? 'This booking code could not be resolved.',
                'error' => 'analyzer_not_configured_or_unsupported',
                'code' => $code,
                'bookmaker' => $validated['bookmaker'] ?? null,
            ], 422);
        }

        $legs = collect($resolved['selections'])->map(function (array $selection) use ($matcher): array {
            $prediction = $matcher->match($selection);
            $accessiblePrediction = $prediction;

            return [
                'fixture' => trim(($selection['home'] ?? '').' vs '.($selection['away'] ?? '')),
                'fixture_id' => $accessiblePrediction?->fixture_id,
                'market' => $selection['market'] ?? null,
                'market_code' => $accessiblePrediction?->market?->code,
                'outcome' => $selection['outcome'] ?? null,
                'outcome_code' => $accessiblePrediction?->outcome_code,
                'model_probability' => $accessiblePrediction === null
                    ? null
                    : (float) $accessiblePrediction->probability,
                'confidence' => $accessiblePrediction?->confidence->value,
                'probability_source' => $accessiblePrediction !== null
                    ? 'model'
                    : 'none',
                'analysis_available' => $accessiblePrediction !== null,
            ];
        });

        $probability = $legs->map(
            fn (array $leg): ?float => $leg['model_probability'],
        );
        $combined = $probability->filter(fn ($value): bool => $value !== null)->count() === $legs->count()
            && $probability->isNotEmpty()
            ? $probability->reduce(
                fn (float $carry, $legProbability): float => $carry * ((float) $legProbability / 100),
                1.0,
            ) * 100
            : null;

        return response()->json([
            'data' => [
                'code' => $code,
                'source' => $resolved['source'],
                'legs' => $legs->values(),
                'count' => $legs->count(),
                'combined_probability' => $combined === null ? null : round($combined, 4),
                'combined_source' => $legs->every(fn (array $leg): bool => $leg['probability_source'] === 'model')
                    ? 'model'
                    : 'model_partial',
                'analysis_available' => $legs->contains('analysis_available', true),
                'suggestions' => $mobile->analyzerSuggestions($legs->all(), $user, true),
            ],
        ]);
    }

    private function extractCode(string $code): string
    {
        $code = trim($code);

        if (preg_match('#/slip/([A-Za-z0-9-]+)#', $code, $matches)) {
            return $matches[1];
        }

        if (preg_match('/BETLY-?(\d+)/i', $code, $matches)) {
            return 'BETLY-'.$matches[1];
        }

        return $code;
    }
}
