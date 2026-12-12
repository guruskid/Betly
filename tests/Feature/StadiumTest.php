<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\StadiumPoll;
use App\Models\StadiumPost;
use App\Models\StadiumPrediction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StadiumTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_the_match_page_renders_the_stadium_sections(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('The Stadium')
            ->assertSee('Community predictions')
            ->assertSee('Market discussions')
            ->assertSee('Live reactions')
            ->assertSee('Polls')
            ->assertSee('Match discussion');
    }

    public function test_guests_cannot_post_to_the_stadium(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();

        $this->post(route('stadium.posts.store', $fixture), [
            'body' => 'I think the home side wins this comfortably.',
        ])->assertRedirect(route('login'));

        $this->assertSame(0, StadiumPost::count());
    }

    public function test_a_member_can_post_a_discussion_and_reply_to_it(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('stadium.posts.store', $fixture), [
            'body' => 'Their midfield is missing two starters today.',
        ]);

        $response->assertOk()->assertJsonPath('message', 'Posted to the Stadium.');
        $this->assertStringContainsString('Their midfield is missing two starters', (string) $response->json('post_html'));

        $post = StadiumPost::firstOrFail();

        $this->actingAs($user)->postJson(route('stadium.posts.store', $fixture), [
            'body' => 'That is why the draw looks live.',
            'parent_id' => $post->id,
        ])->assertOk();

        $reply = StadiumPost::whereNotNull('parent_id')->firstOrFail();

        $this->assertSame($post->id, $reply->parent_id);
        $this->assertSame($fixture->id, $reply->fixture_id);
    }

    public function test_likes_toggle_and_are_counted_once_per_member(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $author = User::factory()->create();
        $reader = User::factory()->create();

        $post = StadiumPost::create([
            'fixture_id' => $fixture->id,
            'user_id' => $author->id,
            'kind' => 'discussion',
            'body' => 'Backing the over here.',
        ]);

        $this->actingAs($reader)
            ->postJson(route('stadium.posts.like', $post))
            ->assertOk()
            ->assertJsonPath('liked', true)
            ->assertJsonPath('likes', 1);

        $this->actingAs($reader)
            ->postJson(route('stadium.posts.like', $post))
            ->assertOk()
            ->assertJsonPath('liked', false)
            ->assertJsonPath('likes', 0);
    }

    public function test_community_picks_are_tallied_per_market_and_outcome(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->postJson(route('stadium.picks.store', $fixture), [
            'market_id' => $market->id,
            'outcome_code' => 'home',
        ])->assertOk()->assertJsonPath('message', 'Community pick saved.');

        $response = $this->actingAs($second)->postJson(route('stadium.picks.store', $fixture), [
            'market_id' => $market->id,
            'outcome_code' => 'away',
        ])->assertOk();

        $this->assertSame(2, StadiumPrediction::where('fixture_id', $fixture->id)->count());
        $this->assertStringContainsString('data-stadium-community', (string) $response->json('community_html'));
        $this->assertStringContainsString('50.0%', (string) $response->json('community_html'));
    }

    public function test_a_poll_can_be_created_and_votes_can_change(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('stadium.polls.store', $fixture), [
            'question' => 'Will both teams score?',
            'options' => ['Yes', 'No'],
        ])->assertOk()->assertJsonPath('message', 'Poll created.');

        $poll = StadiumPoll::with('options')->firstOrFail();
        $yes = $poll->options->firstWhere('label', 'Yes');
        $no = $poll->options->firstWhere('label', 'No');

        $this->actingAs($user)->postJson(route('stadium.polls.vote', $poll), [
            'option_id' => $yes->id,
        ])->assertOk();

        $this->assertSame(1, (int) $yes->fresh()->votes_count);

        $this->actingAs($user)->postJson(route('stadium.polls.vote', $poll), [
            'option_id' => $no->id,
        ])->assertOk();

        $this->assertSame(0, (int) $yes->fresh()->votes_count);
        $this->assertSame(1, (int) $no->fresh()->votes_count);
        $this->assertSame(1, $poll->votes()->count());
    }

    public function test_reactions_only_accept_the_allowed_emojis(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('stadium.reactions.store', $fixture), [
            'emoji' => '🔥',
        ])->assertOk()->assertJsonStructure(['counts', 'total', 'stream_html']);

        $this->actingAs($user)->postJson(route('stadium.reactions.store', $fixture), [
            'emoji' => '💩',
        ])->assertStatus(422);
    }

    public function test_old_live_reactions_are_pruned_and_recent_ones_kept(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $user = User::factory()->create();

        $old = StadiumPost::create([
            'fixture_id' => $fixture->id,
            'user_id' => $user->id,
            'kind' => 'reaction',
            'emoji' => '🔥',
        ]);
        $old->forceFill(['created_at' => now()->subDays(30)])->save();

        $fresh = StadiumPost::create([
            'fixture_id' => $fixture->id,
            'user_id' => $user->id,
            'kind' => 'reaction',
            'emoji' => '⚽',
        ]);

        $this->artisan('betly:prune-stadium', ['--days' => 14])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($fresh);
    }

    public function test_only_the_author_or_an_admin_can_remove_a_post(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $author = User::factory()->create();
        $stranger = User::factory()->create();

        $post = StadiumPost::create([
            'fixture_id' => $fixture->id,
            'user_id' => $author->id,
            'kind' => 'discussion',
            'body' => 'This line is moving fast.',
        ]);

        $this->actingAs($stranger)
            ->deleteJson(route('stadium.posts.destroy', $post))
            ->assertForbidden();

        $this->actingAs($author)
            ->deleteJson(route('stadium.posts.destroy', $post))
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertTrue($post->fresh()->is_hidden);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertDontSee('This line is moving fast.');
    }

    private function fixtureWithMarket(): Fixture
    {
        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addHours(4),
            'status' => FixtureStatus::Scheduled,
        ]);

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        foreach ([
            ['outcome_code' => 'home', 'outcome_label' => 'Home Win', 'probability' => 52.4],
            ['outcome_code' => 'draw', 'outcome_label' => 'Draw', 'probability' => 25.1],
            ['outcome_code' => 'away', 'outcome_label' => 'Away Win', 'probability' => 22.5],
        ] as $row) {
            Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'confidence' => 'medium',
                ...$row,
            ]);
        }

        return $fixture;
    }
}
