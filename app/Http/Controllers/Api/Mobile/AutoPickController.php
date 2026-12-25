<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlanAccessService;
use App\Services\Mobile\MobileDataService;
use App\Services\Prediction\AutoPickService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AutoPickController extends Controller
{
    public function __invoke(
        Request $request,
        AutoPickService $autoPick,
        PlanAccessService $access,
        MobileDataService $mobile,
    ): JsonResponse {
        $validated = $request->validate([
            'target_odds' => [
                'required',
                'numeric',
                'min:1.1',
                'max:'.(float) config('plans.auto_pick_premium_max_target', 50.0),
            ],
            'date' => [
                'required',
                Rule::in(AutoPickService::DATE_FILTERS),
            ],
        ]);

        $user = $request->user();
        $targetOdds = round((float) $validated['target_odds'], 2);

        if (! $access->canAutoPickTarget($targetOdds, $user)) {
            return response()->json([
                'message' => 'Target total odds above '.number_format($access->maxAutoPickTarget($user), 2)
                    .' are part of Pro. Upgrade to unlock 5, 10 and 20 odds and up to 20 selections.',
                'error' => 'auto_pick_pro_required',
                'upgrade' => true,
                'pricing_url' => route('pricing'),
            ], 403);
        }

        $result = $autoPick->pick($user, $validated['date'], $targetOdds);

        if ($result['selections']->isEmpty()) {
            return response()->json([
                'message' => $result['message'],
                'error' => 'auto_pick_no_matches',
            ], 422);
        }

        return response()->json([
            'data' => [
                'date' => $result['date'],
                'date_label' => $result['date_label'],
                'target_odds' => $result['target_odds'],
                'combined_odds' => $result['combined_odds'],
                'combined_probability' => $result['combined_probability'],
                'reached' => $result['reached'],
                'max_selections' => $result['max_selections'],
                'message' => $result['message'],
                'selections' => $result['selections']
                    ->map(function (array $row) use ($mobile, $user): array {
                        $prediction = $row['prediction'];
                        $fixture = $row['fixture'];

                        return [
                            'prediction_id' => $prediction->id,
                            'fixture_id' => $fixture->id,
                            'effective_odds' => round((float) $row['odds'], 3),
                            'odds_source' => $row['odds_source'],
                            'prediction' => $mobile->prediction($prediction),
                            'fixture' => $mobile->fixture($fixture, $user, false, false),
                        ];
                    })
                    ->values()
                    ->all(),
            ],
        ]);
    }
}
