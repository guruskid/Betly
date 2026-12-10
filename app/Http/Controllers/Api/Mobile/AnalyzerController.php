<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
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
    ): JsonResponse {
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

        $legs = collect($resolved['selections'])->map(function (array $selection) use ($matcher, $mobile, $request): array {
            $prediction = $matcher->match($selection);
            $accessiblePrediction = $prediction && $mobile->canAccess($prediction, $request->user())
                ? $prediction
                : null;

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
                'suggestions' => $mobile->analyzerSuggestions($legs->all(), $request->user()),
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
