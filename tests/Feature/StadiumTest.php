<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\StadiumPost;
use App\Models\StadiumPrediction;
use App\Models\User;
use App\Services\Stadium\StadiumService;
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
            ->assertSee('Crowd vs model')
            ->assertSee('Crowd numbers')
            ->assertSee('The debate')
            ->assertSee('Leaderboard')
            ->assertSee('How it works');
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
        ])->assertOk()->assertJsonPath('message', 'Crowd pick saved.');

        $response = $this->actingAs($second)->postJson(route('stadium.picks.store', $fixture), [
            'market_id' => $market->id,
            'outcome_code' => 'away',
        ])->assertOk();

        $this->assertSame(2, StadiumPrediction::where('fixture_id', $fixture->id)->count());
        $this->assertStringContainsString('data-stadium-community', (string) $response->json('community_html'));
        $this->assertStringContainsString('50.0%', (string) $response->json('community_html'));
    }

    public function test_crowd_picks_can_diverge_from_the_model(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $users = User::factory()->count(3)->create();

        StadiumPrediction::create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'user_id' => $users[0]->id,
            'outcome_code' => 'home',
        ]);

        foreach ([$users[1], $users[2]] as $user) {
            StadiumPrediction::create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'user_id' => $user->id,
                'outcome_code' => 'away',
            ]);
        }

        $crowd = collect(app(StadiumService::class)->community($fixture, null))
            ->firstWhere('market_code', 'match_result');

        $this->assertFalse($crowd['agreement']);
        $this->assertSame('Away Win', $crowd['crowd_top_label']);
        $this->assertSame('Home Win', $crowd['model_top_label']);
        $this->assertSame(66.7, $crowd['crowd_top_share']);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Crowd backs')
            ->assertSee('Away Win');
    }

    public function test_settled_picks_appear_as_called_it_receipts(): void
    {
        $this->seed();

        $fixture = $this->fixtureWithMarket();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $fixture->update([
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 0,
        ]);

        $home = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('prediction_market_id', $market->id)
            ->where('outcome_code', 'home')
            ->firstOrFail();

        PredictionResult::create([
            'prediction_id' => $home->id,
            'status' => 'won',
            'actual_outcome' => 'home',
            'resolved_at' => now(),
        ]);

        $user = User::factory()->create();

        StadiumPrediction::create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'user_id' => $user->id,
            'outcome_code' => 'home',
        ]);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Called it')
            ->assertSee('100.0%');
    }

    public function test_the_leaderboard_tracks_settled_crowd_picks(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $fixture = Fixture::factory()->finished()->create();

            $prediction = Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'home',
                'outcome_label' => 'Home Win',
            ]);

            PredictionResult::create([
                'prediction_id' => $prediction->id,
                'status' => 'won',
                'actual_outcome' => 'home',
                'resolved_at' => now(),
            ]);

            StadiumPrediction::create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'user_id' => $user->id,
                'outcome_code' => 'home',
            ]);
        }

        $board = app(StadiumService::class)->leaderboard($user);

        $this->assertNotEmpty($board['leaders']);
        $this->assertSame($user->id, $board['leaders'][0]['user_id']);
        $this->assertSame(5, $board['leaders'][0]['wins']);
        $this->assertSame(5, $board['leaders'][0]['total']);
        $this->assertSame(100.0, $board['leaders'][0]['accuracy']);
        $this->assertSame(5, $board['mine']['total']);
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
