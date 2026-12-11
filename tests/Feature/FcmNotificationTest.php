<?php

namespace Tests\Feature;

use App\Models\MobileDevice;
use App\Models\User;
use App\Services\FcmNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcmNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_mobile_device_registration_requires_authentication(): void
    {
        $this->postJson('/api/v1/mobile/devices', ['token' => 'device-token'])
            ->assertUnauthorized();
    }

    public function test_mobile_device_can_be_registered_and_unregistered(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->postJson('/api/v1/mobile/devices', [
                'token' => 'fcm-token-123',
                'platform' => 'android',
                'device_name' => 'Pixel 9',
                'app_version' => '1.0.0',
            ])
            ->assertCreated()
            ->assertJsonPath('data.registered', true)
            ->assertJsonPath('data.platform', 'android');

        $this->assertDatabaseHas('mobile_devices', [
            'user_id' => $user->id,
            'token' => 'fcm-token-123',
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/mobile/devices/unregister', ['token' => 'fcm-token-123'])
            ->assertOk()
            ->assertJsonPath('data.unregistered', true);

        $this->assertDatabaseMissing('mobile_devices', ['token' => 'fcm-token-123']);
    }

    public function test_registering_an_existing_token_moves_it_to_the_new_account(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        MobileDevice::query()->create([
            'user_id' => $first->id,
            'token' => 'shared-device-token',
            'platform' => 'ios',
        ]);

        $this->withToken($this->tokenFor($second))
            ->postJson('/api/v1/mobile/devices', ['token' => 'shared-device-token', 'platform' => 'ios'])
            ->assertCreated();

        $this->assertDatabaseHas('mobile_devices', [
            'user_id' => $second->id,
            'token' => 'shared-device-token',
        ]);
        $this->assertDatabaseMissing('mobile_devices', ['user_id' => $first->id]);
    }

    public function test_mobile_device_can_toggle_push_preferences(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->patchJson('/api/v1/mobile/notifications/preferences', ['push_enabled' => true])
            ->assertOk()
            ->assertJsonPath('data.push_enabled', true);

        $this->assertDatabaseHas('notification_preferences', [
            'user_id' => $user->id,
            'push_predictions' => true,
            'push_results' => true,
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/mobile/notifications/preferences', ['push_enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.push_enabled', false);

        $this->assertDatabaseHas('notification_preferences', [
            'user_id' => $user->id,
            'push_predictions' => false,
            'push_results' => false,
        ]);
    }

    public function test_fcm_is_disabled_without_service_account_credentials(): void
    {
        config()->set('services.firebase.project_id', null);
        config()->set('services.firebase.credentials_json', null);
        config()->set('services.firebase.credentials_path', null);

        $user = User::factory()->create();
        $user->mobileDevices()->create(['token' => 'device-token', 'platform' => 'android']);

        $service = app(FcmNotificationService::class);

        $this->assertFalse($service->isConfigured());
        $this->assertSame(0, $service->send($user, ['title' => 'Hello']));
    }

    public function test_fcm_sends_to_every_registered_device_of_the_user(): void
    {
        $this->configureFirebase();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.test-token',
                'expires_in' => 3600,
            ]),
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/betly-test/messages/1']),
        ]);

        $user = User::factory()->create();
        $user->mobileDevices()->create(['token' => 'android-token', 'platform' => 'android']);
        $user->mobileDevices()->create(['token' => 'ios-token', 'platform' => 'ios']);

        $delivered = app(FcmNotificationService::class)->send($user, [
            'title' => 'New Betly prediction',
            'body' => 'Arsenal vs Chelsea: Home Win',
            'url' => 'https://betly.test/predictions/1',
        ]);

        $this->assertSame(2, $delivered);

        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), 'messages:send')) {
                return false;
            }

            return $request->hasHeader('Authorization', 'Bearer ya29.test-token')
                && $request['message']['notification']['title'] === 'New Betly prediction'
                && $request['message']['android']['priority'] === 'high'
                && $request['message']['data']['url'] === 'https://betly.test/predictions/1';
        });
    }

    public function test_fcm_removes_tokens_that_firebase_reports_as_unregistered(): void
    {
        $this->configureFirebase();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.test-token',
            ]),
            'https://fcm.googleapis.com/*' => Http::response([
                'error' => [
                    'status' => 'NOT_FOUND',
                    'message' => 'Requested entity was not found.',
                    'details' => [['errorCode' => 'UNREGISTERED']],
                ],
            ], 404),
        ]);

        $user = User::factory()->create();
        $user->mobileDevices()->create(['token' => 'stale-token', 'platform' => 'android']);

        $delivered = app(FcmNotificationService::class)->send($user, ['title' => 'Hello']);

        $this->assertSame(0, $delivered);
        $this->assertDatabaseMissing('mobile_devices', ['token' => 'stale-token']);
    }

    private function configureFirebase(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $privateKey);

        config()->set('services.firebase.project_id', 'betly-test');
        config()->set('services.firebase.credentials_path', null);
        config()->set('services.firebase.credentials_json', base64_encode((string) json_encode([
            'type' => 'service_account',
            'project_id' => 'betly-test',
            'client_email' => 'fcm@betly-test.iam.gserviceaccount.com',
            'private_key' => $privateKey,
        ])));
    }

    private function tokenFor(User $user): string
    {
        $plainToken = 'predit_'.str()->random(40);
        $user->mobileAccessTokens()->create([
            'token_hash' => hash('sha256', $plainToken),
            'name' => 'Test device',
            'expires_at' => now()->addDay(),
        ]);

        return $plainToken;
    }
}
