<?php

namespace Tests\Feature;

use App\Http\Controllers\PreferenceController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NotificationPreferenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::patch('/testing/notification-preferences', [PreferenceController::class, 'update'])
            ->middleware('web');
    }

    public function test_authenticated_user_notification_preferences_are_persisted(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patch('/testing/notification-preferences', [
            'email_predictions' => 1,
            'email_results' => 0,
            'email_digest' => 1,
            'push_predictions' => 0,
            'push_results' => 1,
            'responsible_play_reminders' => 0,
            'digest_hour' => 22,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('notification_preferences', [
            'user_id' => $user->id,
            'email_predictions' => 1,
            'email_results' => 0,
            'email_digest' => 1,
            'push_predictions' => 0,
            'push_results' => 1,
            'responsible_play_reminders' => 0,
            'digest_hour' => 22,
        ]);
    }

    public function test_notification_preference_update_rejects_an_invalid_digest_hour(): void
    {
        $user = User::factory()->create();

        $response = $this->from('/profile')->actingAs($user)->patch('/testing/notification-preferences', [
            'email_predictions' => 1,
            'email_results' => 1,
            'email_digest' => 1,
            'push_predictions' => 0,
            'push_results' => 0,
            'responsible_play_reminders' => 1,
            'digest_hour' => 24,
        ]);

        $response->assertRedirect('/profile');
        $response->assertInvalid(['digest_hour']);
        $this->assertDatabaseMissing('notification_preferences', ['user_id' => $user->id]);
    }
}
