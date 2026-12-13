<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeagueFilterOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_filter_options_keep_one_row_per_competition_and_country(): void
    {
        $stale = League::factory()->create([
            'name' => 'La Liga',
            'country' => 'Spain',
            'season' => 2018,
            'priority' => 10,
        ]);

        $current = League::factory()->create([
            'name' => 'La Liga',
            'country' => 'Spain',
            'season' => 2026,
            'priority' => 2,
        ]);

        $german = League::factory()->create([
            'name' => 'Bundesliga',
            'country' => 'Germany',
            'priority' => 4,
        ]);

        $austrian = League::factory()->create([
            'name' => 'Bundesliga',
            'country' => 'Austria',
            'priority' => 10,
        ]);

        $inactive = League::factory()->create([
            'name' => 'La Liga',
            'country' => 'Spain',
            'is_active' => false,
            'priority' => 1,
        ]);

        $options = League::filterOptions();

        $this->assertFalse($options->contains('id', $stale->id));
        $this->assertFalse($options->contains('id', $inactive->id));
        $this->assertTrue($options->contains('id', $current->id));
        $this->assertTrue($options->contains('id', $german->id));
        $this->assertTrue($options->contains('id', $austrian->id));
        $this->assertSame(3, $options->count());

        $this->assertSame('La Liga (Spain)', $current->filterLabel());
        $this->assertSame('Bundesliga (Germany)', $german->filterLabel());
    }

    public function test_filter_options_count_the_matches_listed_by_the_page_scope(): void
    {
        $league = League::factory()->create([
            'name' => 'Jupiler Pro League',
            'country' => 'Belgium',
        ]);

        Fixture::factory()->count(2)->create(['league_id' => $league->id]);
        Fixture::factory()->finished()->create(['league_id' => $league->id]);

        $upcoming = League::filterOptions()->firstWhere('id', $league->id);
        $finished = League::filterOptions(fn (Builder $query) => $query->finished())->firstWhere('id', $league->id);

        $this->assertSame(2, (int) $upcoming->matches_count);
        $this->assertSame(1, (int) $finished->matches_count);
    }
}
