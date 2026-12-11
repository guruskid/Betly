<?php

namespace App\Services;

use App\Models\Prediction;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

class NotificationAccessService
{
    public function __construct(private readonly PlanAccessService $access) {}

    /**
     * Hide notifications that contain predictions the user can no longer access.
     *
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return Collection<int, DatabaseNotification>
     */
    public function filter(Collection $notifications, User $user): Collection
    {
        return $notifications
            ->filter(fn (DatabaseNotification $notification): bool => $this->canView($notification, $user))
            ->values();
    }

    public function canView(DatabaseNotification $notification, User $user): bool
    {
        $data = $notification->data ?? [];
        $type = $data['type'] ?? null;

        if ($type === 'daily_prediction_digest') {
            foreach ((array) ($data['predictions'] ?? []) as $row) {
                if (is_array($row) && $this->canViewPredictionId($row['prediction_id'] ?? null, $user)) {
                    return true;
                }
            }

            return false;
        }

        if (in_array($type, ['prediction_published', 'prediction_settled'], true)) {
            return $this->canViewPredictionId($data['prediction_id'] ?? null, $user);
        }

        return true;
    }

    private function canViewPredictionId(mixed $id, User $user): bool
    {
        if (! is_numeric($id)) {
            return true;
        }

        $prediction = Prediction::query()->with('market')->find((int) $id);

        return $prediction === null || $this->access->canAccessPrediction($prediction, $user);
    }
}
