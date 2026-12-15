<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\Team;
use App\Services\Football\LeagueResolver;
use App\Services\Football\TeamNameResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportEntityResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_league_aliases_attach_history_to_the_existing_top_league(): void
    {
        $league = League::factory()->create([
            'name' => 'Spanish La Liga',
            'country' => 'Spain',
        ]);

        $resolved = app(LeagueResolver::class)->resolve('La Liga', 'Spain', 2026, 'csv:SP1:2026');

        $this->assertSame($league->id, $resolved->id);
        $this->assertSame(1, League::query()->count());
    }

    public function test_bundesliga_does_not_resolve_to_second_bundesliga(): void
    {
        $top = League::factory()->create([
            'name' => 'German Bundesliga',
            'country' => 'Germany',
        ]);
        League::factory()->create([
            'name' => 'German 2. Bundesliga',
            'country' => 'Germany',
        ]);

        $resolved = app(LeagueResolver::class)->resolve('Bundesliga', 'Germany', 2026, 'csv:D1:2026');

        $this->assertSame($top->id, $resolved->id);
    }

    public function test_team_resolution_respects_country_and_common_aliases(): void
    {
        $forest = Team::factory()->create([
            'name' => 'Nottingham Forest',
            'slug' => 'nottingham-forest',
            'country' => 'England',
        ]);
        $warri = Team::factory()->create([
            'name' => 'Warri Wolves',
            'slug' => 'warri-wolves',
            'country' => 'Nigeria',
        ]);

        $resolver = app(TeamNameResolver::class);

        $this->assertSame($forest->id, $resolver->resolve("Nott'm Forest", 'England')->id);

        // "Wolves" in England must never borrow a Nigerian club that happens
        // to share the token.
        $wolves = $resolver->resolve('Wolves', 'England');

        $this->assertNotSame($warri->id, $wolves->id);
        $this->assertSame('England', $wolves->country);
        $this->assertSame('wolverhampton-wanderers', $wolves->slug);
    }
}
