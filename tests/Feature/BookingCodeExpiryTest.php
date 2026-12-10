<?php

namespace Tests\Feature;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BookmakerBookingCode;
use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingCodeExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_codes_are_removed_after_the_first_match_kicks_off(): void
    {
        [$slip, $fixture] = $this->confirmedSlip();
        $fixture->update(['kickoff_at' => now()->subHour()]);

        $this->artisan('betly:expire-booking-codes')->assertExitCode(0);

        $slip->refresh();

        $this->assertNull($slip->code);
        $this->assertSame(BookingCodeStatus::Unavailable, $slip->code_status);
        $this->assertSame('first_fixture_started', $slip->meta['code_deleted_reason']);
        $this->assertDatabaseMissing('bookmaker_booking_codes', ['betting_slip_id' => $slip->id]);
    }

    public function test_future_codes_are_kept(): void
    {
        [$slip, $fixture] = $this->confirmedSlip();

        $this->artisan('betly:expire-booking-codes')->assertExitCode(0);

        $this->assertSame('TEST9JA', $slip->fresh()->code);
        $this->assertDatabaseHas('bookmaker_booking_codes', ['betting_slip_id' => $slip->id]);
        $this->assertTrue($fixture->kickoff_at->isFuture());
    }

    public function test_slips_are_deleted_after_every_match_has_kicked_off(): void
    {
        [$slip, $fixture] = $this->confirmedSlip();
        $fixture->update(['kickoff_at' => now()->subHour()]);

        $this->artisan('betly:delete-past-slips')->assertExitCode(0);

        $this->assertDatabaseMissing('betting_slips', ['id' => $slip->id]);
        $this->assertDatabaseMissing('betting_slip_selections', ['betting_slip_id' => $slip->id]);
    }

    public function test_future_slips_are_not_deleted(): void
    {
        [$slip] = $this->confirmedSlip();

        $this->artisan('betly:delete-past-slips')->assertExitCode(0);

        $this->assertDatabaseHas('betting_slips', ['id' => $slip->id]);
    }

    public function test_dry_run_reports_without_deleting(): void
    {
        [$slip, $fixture] = $this->confirmedSlip();
        $fixture->update(['kickoff_at' => now()->subHour()]);

        $this->artisan('betly:expire-booking-codes', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame('TEST9JA', $slip->fresh()->code);
        $this->assertDatabaseHas('bookmaker_booking_codes', ['betting_slip_id' => $slip->id]);
    }

    /**
     * @return array{0: BettingSlip, 1: Fixture}
     */
    private function confirmedSlip(): array
    {
        $this->seed();

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate($user, Plan::where('slug', 'pro-monthly')->firstOrFail());

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'is_recommended' => true,
        ]);

        $slip = app(BettingSlipService::class)->create($user, 'betking', [$prediction->id]);
        $slip->forceFill([
            'code' => 'TEST9JA',
            'code_status' => BookingCodeStatus::Confirmed,
        ])->save();

        BookmakerBookingCode::create([
            'betting_slip_id' => $slip->id,
            'bookmaker_integration_id' => $slip->bookmaker_integration_id,
            'code' => 'TEST9JA',
            'status' => BookingCodeStatus::Confirmed,
            'generated_at' => now(),
        ]);

        return [$slip->fresh(), $fixture];
    }
}
