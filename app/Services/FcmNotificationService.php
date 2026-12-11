<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmNotificationService
{
    /**
     * Send a native push notification to every device registered to the user.
     *
     * @param  array<string, mixed>  $payload
     * @return int Number of devices that accepted the message.
     */
    public function send(User $user, array $payload): int
    {
        $credentials = $this->credentials();

        if ($credentials === null) {
            return 0;
        }

        $devices = $user->mobileDevices()->get();

        if ($devices->isEmpty()) {
            return 0;
        }

        $accessToken = $this->accessToken($credentials);

        if ($accessToken === null) {
            return 0;
        }

        $delivered = 0;
        $endpoint = sprintf(
            'https://fcm.googleapis.com/v1/projects/%s/messages:send',
            rawurlencode((string) $credentials['project_id']),
        );

        foreach ($devices as $device) {
            try {
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->timeout((int) config('services.firebase.timeout', 10))
                    ->post($endpoint, $this->message($device->token, $payload));
            } catch (Throwable $exception) {
                Log::warning('FCM delivery failed', [
                    'user_id' => $user->id,
                    'device_id' => $device->id,
                    'reason' => $exception->getMessage(),
                ]);

                continue;
            }

            if ($response->successful()) {
                $device->forceFill(['last_used_at' => now()])->save();
                $delivered++;

                continue;
            }

            if ($this->tokenIsInvalid($response)) {
                $device->delete();

                continue;
            }

            Log::warning('FCM delivery failed', [
                'user_id' => $user->id,
                'device_id' => $device->id,
                'status' => $response->status(),
                'reason' => $response->json('error.message'),
            ]);
        }

        return $delivered;
    }

    public function isConfigured(): bool
    {
        return $this->credentials() !== null;
    }

    /**
     * @return array{client_email: string, private_key: string, project_id: string}|null
     */
    private function credentials(): ?array
    {
        $raw = null;
        $credentialsJson = config('services.firebase.credentials_json');
        $credentialsPath = config('services.firebase.credentials_path');

        if (is_string($credentialsJson) && trim($credentialsJson) !== '') {
            $decoded = base64_decode(trim($credentialsJson), true);
            $raw = $decoded !== false && str_contains($decoded, '{')
                ? $decoded
                : $credentialsJson;
        } elseif (is_string($credentialsPath) && $credentialsPath !== '' && is_file($credentialsPath)) {
            $raw = file_get_contents($credentialsPath) ?: null;
        }

        if ($raw === null) {
            return null;
        }

        $data = json_decode($raw, true);

        if (! is_array($data)) {
            return null;
        }

        $clientEmail = $data['client_email'] ?? null;
        $privateKey = $data['private_key'] ?? null;
        $projectId = config('services.firebase.project_id') ?: ($data['project_id'] ?? null);

        if (! is_string($clientEmail) || ! is_string($privateKey) || ! is_string($projectId) || $projectId === '') {
            return null;
        }

        return [
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'project_id' => $projectId,
        ];
    }

    /**
     * @param  array{client_email: string, private_key: string, project_id: string}  $credentials
     */
    private function accessToken(array $credentials): ?string
    {
        $cacheKey = 'firebase:access-token:'.sha1($credentials['client_email']);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $assertion = $this->signedAssertion($credentials);

        if ($assertion === null) {
            return null;
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('services.firebase.timeout', 10))
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ]);
        } catch (Throwable $exception) {
            Log::warning('FCM token request failed', ['reason' => $exception->getMessage()]);

            return null;
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            Log::warning('FCM token request rejected', [
                'status' => $response->status(),
                'reason' => $response->json('error_description') ?? $response->json('error.message'),
            ]);

            return null;
        }

        Cache::put($cacheKey, $token, 3300);

        return $token;
    }

    /**
     * @param  array{client_email: string, private_key: string, project_id: string}  $credentials
     */
    private function signedAssertion(array $credentials): ?string
    {
        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $segments = [
            $this->base64UrlEncode((string) json_encode($header)),
            $this->base64UrlEncode((string) json_encode($claims)),
        ];
        $signingInput = implode('.', $segments);
        $privateKey = openssl_pkey_get_private($credentials['private_key']);

        if ($privateKey === false) {
            Log::warning('FCM private key could not be loaded');

            return null;
        }

        if (! openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $segments[] = $this->base64UrlEncode($signature);

        return implode('.', $segments);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function message(string $token, array $payload): array
    {
        $title = (string) ($payload['title'] ?? 'Betly');
        $body = (string) ($payload['body'] ?? '');
        $data = collect($payload)
            ->except(['title', 'body', 'icon'])
            ->map(fn (mixed $value): string => is_scalar($value) || $value === null
                ? (string) $value
                : (string) json_encode($value))
            ->all();

        $message = [
            'message' => [
                'token' => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'android' => [
                    'priority' => 'high',
                    'notification' => [
                        'channel_id' => 'betly_default',
                        'sound' => 'default',
                    ],
                ],
                'apns' => [
                    'headers' => ['apns-priority' => '10'],
                    'payload' => ['aps' => ['sound' => 'default']],
                ],
            ],
        ];

        if ($data !== []) {
            $message['message']['data'] = $data;
        }

        return $message;
    }

    private function tokenIsInvalid(Response $response): bool
    {
        if ($response->status() === 404) {
            return true;
        }

        $status = (string) $response->json('error.status');
        $message = strtolower((string) $response->json('error.message'));
        $errorCode = (string) $response->json('error.details.0.errorCode');

        return $status === 'NOT_FOUND'
            || $errorCode === 'UNREGISTERED'
            || ($status === 'INVALID_ARGUMENT' && str_contains($message, 'token'));
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
