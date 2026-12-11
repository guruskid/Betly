<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\FcmNotificationService;
use App\Services\PushNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPushNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $userId,
        public array $payload,
        public string $preference,
    ) {}

    public function handle(PushNotificationService $push, FcmNotificationService $fcm): void
    {
        $user = User::query()->with('notificationPreferences')->find($this->userId);

        if (! $user || ! (bool) data_get($user->notificationPreferences, $this->preference, false)) {
            return;
        }

        $push->send($user, $this->payload);
        $fcm->send($user, $this->payload);
    }
}
