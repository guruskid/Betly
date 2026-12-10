<?php

namespace Tests\Feature;

use App\Models\BettingSlip;
use App\Models\Fixture;
use App\Models\MobileAccessToken;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SlipPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_can_open_a_slip(): void
    {
        [$slip, $owner] = $this->slip();
        $other = User::factory()->create();

        $this->actingAs($owner)
            ->get(route('slips.show', $slip->share_token))
            ->assertOk();

        $this->actingAs($other)
            ->get(route('slips.show', $slip->share_token))
            ->assertNotFound();

        $this->actingAs($other)
            ->get(route('slips.selections', $slip->share_token))
            ->assertNotFound();

        $this->actingAs($other)
            ->get(route('slips.copy', $slip->share_token))
            ->assertNotFound();
    }

    public function test_mobile_slip_detail_is_owner_only(): void
    {
        [$slip, $owner] = $this->slip();
        $other = User::factory()->create();

        $this->withToken($this->tokenFor($owner))
            ->getJson('/api/v1/mobile/slips/'.$slip->share_token)
            ->assertOk();

        $this->withToken($this->tokenFor($other))
            ->getJson('/api/v1/mobile/slips/'.$slip->share_token)
            ->assertNotFound();
    }

    /**
     * @return array{0: BettingSlip, 1: User}
     */
    private function slip(): array
    {
        $this->seed();

        $owner = User::factory()->create();
        app(SubscriptionService::class)->activate($owner, Plan::where('slug', 'pro-monthly')->firstOrFail());

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'is_recommended' => true,
        ]);

        $slip = app(BettingSlipService::class)->create($owner, 'betking', [$prediction->id]);

        return [$slip, $owner];
    }

    private function tokenFor(User $user): string
    {
        $plain = 'predit_'.Str::random(64);

        MobileAccessToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'name' => 'Test',
            'expires_at' => now()->addDay(),
        ]);

        return $plain;
    }
}
