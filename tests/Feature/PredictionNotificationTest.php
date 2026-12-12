<?php

namespace Tests\Feature;

use App\Enums\PredictionConfidence;
use App\Enums\PredictionStatus;
use App\Jobs\SendPushNotificationJob;
use App\Models\Fixture;
use App\Models\NotificationPreference;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
use App\Models\User;
use App\Models\UserFollow;
use App\Notifications\DailyPredictionDigestNotification;
use App\Notifications\PredictionPublishedNotification;
use App\Notifications\PredictionSettledNotification;
use App\Services\PredictionNotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PredictionNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_notification_persists_database_payload_and_mail_channel(): void
    {
        $user = User::factory()->create();
        NotificationPreference::create([
            'user_id' => $user->id,
            'email_predictions' => true,
        ]);
        $prediction = $this->recommendedPrediction();

        $notificationInstance = new PredictionPublishedNotification($prediction);
        $user->notifyNow($notificationInstance);

        $notification = $user->notifications()->firstOrFail();
        $this->assertSame(['database', 'mail'], $notificationInstance->via($user));
        $this->assertSame('prediction_published', $notification->data['type']);
        $this->assertSame($prediction->id, $notification->data['prediction_id']);
        $this->assertSame($prediction->fixture->fixtureLabel(), $notification->data['fixture']);
        $this->assertSame((float) $prediction->probability, $notification->data['probability']);
    }

    public function test_published_email_explains_the_match_and_pick(): void
    {
        $user = User::factory()->create();
        $prediction = $this->recommendedPrediction();

        $mail = (new PredictionPublishedNotification($prediction))->toMail($user);
        $html = (string) $mail->render();
        $kickoff = $prediction->fixture->kickoff_at->copy()
            ->timezone((string) config('app.timezone'))
            ->format('D, j M Y · H:i T');

        $this->assertStringContainsString($prediction->fixture->fixtureLabel(), $mail->subject);
        $this->assertStringContainsString($prediction->fixture->fixtureLabel(), $html);
        $this->assertStringContainsString($prediction->fixture->league->name, $html);
        $this->assertStringContainsString($kickoff, $html);
        $this->assertStringContainsString('68.5%', $html);
        $this->assertStringContainsString('not guarantees', $html);
        $this->assertStringContainsString('The Betly team', $html);
    }

    public function test_settled_email_reports_the_score_and_result(): void
    {
        $prediction = $this->recommendedPrediction();
        PredictionResult::create([
            'prediction_id' => $prediction->id,
            'status' => PredictionStatus::Won,
            'actual_outcome' => 'Home Win',
            'home_score' => 2,
            'away_score' => 1,
            'resolved_at' => now(),
        ]);
        $user = User::factory()->create();

        $mail = (new PredictionSettledNotification($prediction))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Prediction won: '.$prediction->fixture->fixtureLabel(), $mail->subject);
        $this->assertStringContainsString('Final score', $html);
        $this->assertStringContainsString('2 - 1', $html);
        $this->assertStringContainsString('Winning outcome', $html);
        $this->assertStringContainsString('Home Win', $html);
    }

    public function test_digest_email_lists_predictions_with_their_market_and_kickoff(): void
    {
        $user = User::factory()->create();
        $prediction = $this->recommendedPrediction();

        $mail = (new DailyPredictionDigestNotification(collect([$prediction])))->toMail($user);
        $html = (string) $mail->render();
        $today = now((string) config('app.timezone'))->format('D, j M Y');

        $this->assertStringContainsString($today, $mail->subject);
        $this->assertStringContainsString($prediction->fixture->fixtureLabel(), $html);
        $this->assertStringContainsString($prediction->market->name, $html);
        $this->assertStringContainsString('68.5%', $html);
        $this->assertStringContainsString('not guarantees', $html);
    }

    public function test_notification_channels_honor_disabled_email_and_unverified_users(): void
    {
        $user = User::factory()->unverified()->create();
        NotificationPreference::create([
            'user_id' => $user->id,
            'email_predictions' => true,
            'email_results' => false,
        ]);
        $prediction = $this->recommendedPrediction();

        $published = new PredictionPublishedNotification($prediction);
        $settled = new PredictionSettledNotification($prediction);

        $this->assertSame(['database'], $published->via($user));
        $this->assertSame(['database'], $settled->via($user));
    }

    public function test_settled_notification_contains_the_recorded_result(): void
    {
        $prediction = $this->recommendedPrediction();
        PredictionResult::create([
            'prediction_id' => $prediction->id,
            'status' => PredictionStatus::Won,
            'actual_outcome' => 'Home Win',
            'home_score' => 2,
            'away_score' => 1,
            'resolved_at' => now(),
        ]);
        $user = User::factory()->create();

        $data = (new PredictionSettledNotification($prediction))->toDatabase($user);

        $this->assertSame('prediction_settled', $data['type']);
        $this->assertSame('won', $data['status']);
        $this->assertSame('Home Win', $data['actual_outcome']);
        $this->assertSame('2 - 1', $data['scoreline']);
    }

    public function test_digest_command_only_sends_recommended_predictions_matching_a_followed_team(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        NotificationPreference::create([
            'user_id' => $user->id,
            'email_digest' => true,
            'digest_hour' => now($user->timezone)->hour,
        ]);
        $matching = $this->recommendedPrediction();
        $other = $this->recommendedPrediction();
        UserFollow::create([
            'user_id' => $user->id,
            'followable_type' => Team::class,
            'followable_id' => $matching->fixture->home_team_id,
        ]);

        $this->artisan('notifications:send-daily-prediction-digest', ['--force' => true])
            ->assertSuccessful();

        Notification::assertSentTo(
            $user,
            DailyPredictionDigestNotification::class,
            fn (DailyPredictionDigestNotification $notification): bool => $notification->predictions->modelKeys() === [$matching->id]
                && ! $notification->predictions->contains($other),
        );
    }

    public function test_publishing_dispatches_only_to_interested_users(): void
    {
        Notification::fake();
        Queue::fake();

        $prediction = $this->recommendedPrediction();
        $interested = User::factory()->create();
        $unrelated = User::factory()->create();
        UserFollow::create([
            'user_id' => $interested->id,
            'followable_type' => Team::class,
            'followable_id' => $prediction->fixture->home_team_id,
        ]);

        app(PredictionNotificationDispatcher::class)->published($prediction);

        Notification::assertSentTo($interested, PredictionPublishedNotification::class);
        Notification::assertNotSentTo($unrelated, PredictionPublishedNotification::class);
        Queue::assertPushed(
            SendPushNotificationJob::class,
            fn (SendPushNotificationJob $job): bool => $job->userId === $interested->id
                && $job->preference === 'push_predictions',
        );
    }

    private function recommendedPrediction(): Prediction
    {
        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'home_score' => 2,
            'away_score' => 1,
        ]);
        $market = PredictionMarket::query()->firstOrCreate(
            ['code' => 'match_result'],
            [
                'name' => 'Match Result',
                'category' => 'result',
                'is_active' => true,
                'supports_direct_booking' => true,
                'sort_order' => 1,
            ],
        );

        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'is_recommended' => true,
            'probability' => 68.5,
            'confidence' => PredictionConfidence::High,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
        ]);
    }
}
