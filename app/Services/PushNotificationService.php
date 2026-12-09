<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class PushNotificationService
{
    public function isConfigured(): bool
    {
        return filled(config('services.webpush.vapid_public_key'))
            && filled(config('services.webpush.vapid_private_key'));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(User $user, array $payload): int
    {
        if (! $this->isConfigured()) {
            return 0;
        }

        $subscriptions = $user->pushSubscriptions()->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject' => (string) config('services.webpush.subject'),
                'publicKey' => (string) config('services.webpush.vapid_public_key'),
                'privateKey' => (string) config('services.webpush.vapid_private_key'),
            ],
        ], [
            'TTL' => 3600,
            'urgency' => 'normal',
            'batchSize' => 100,
        ]);
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(
                new Subscription(
                    endpoint: $subscription->endpoint,
                    publicKey: $subscription->public_key,
                    authToken: $subscription->auth_token,
                    contentEncoding: ContentEncoding::aes128gcm,
                ),
                $encoded,
            );
        }

        $delivered = 0;

        foreach ($webPush->flush() as $report) {
            $stored = $subscriptions->first(
                fn (PushSubscription $subscription): bool => hash_equals(
                    hash('sha256', $subscription->endpoint),
                    hash('sha256', $report->getEndpoint()),
                ),
            );

            if ($report->isSubscriptionExpired() && $stored !== null) {
                $stored->delete();

                continue;
            }

            if ($report->isSuccess()) {
                $stored?->forceFill(['last_used_at' => now()])->save();
                $delivered++;

                continue;
            }

            Log::warning('Web push delivery failed', [
                'user_id' => $user->id,
                'endpoint' => $report->getEndpoint(),
                'reason' => $report->getReason(),
            ]);
        }

        return $delivered;
    }
}
