<?php

namespace Tests\Feature;

use App\Services\Bookmakers\BetKingBooker;
use App\Services\Bookmakers\SportyBetBooker;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class BookmakerWarmCommandTest extends TestCase
{
    public function test_betking_warmer_does_not_fail_the_scheduler_during_an_outage(): void
    {
        $this->mock(
            BetKingBooker::class,
            fn (MockInterface $mock) => $mock
                ->shouldReceive('warm')
                ->once()
                ->andThrow(new RuntimeException('DNS unavailable')),
        );

        $this->artisan('betking:warm-feeds', ['--days' => 1])
            ->expectsOutputToContain('temporarily unavailable')
            ->assertSuccessful();
    }

    public function test_sportybet_warmer_does_not_fail_the_scheduler_during_an_outage(): void
    {
        $this->mock(
            SportyBetBooker::class,
            fn (MockInterface $mock) => $mock
                ->shouldReceive('warm')
                ->once()
                ->andThrow(new RuntimeException('DNS unavailable')),
        );

        $this->artisan('sportybet:warm-feeds', ['--days' => 1])
            ->expectsOutputToContain('temporarily unavailable')
            ->assertSuccessful();
    }
}
