<?php

namespace App\Services;

use App\Jobs\SendPushNotificationJob;
use App\Models\League;
use App\Models\Prediction;
use App\Models\Team;
use App\Models\User;
use App\Notifications\PredictionPublishedNotification;
use App\Notifications\PredictionSettledNotification;
use App\Services\Billing\PlanAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PredictionNotificationDispatcher
{
    public function __construct(private readonly PlanAccessService $access) {}

    public function published(Prediction $prediction): void
    {
        $prediction->loadMissing(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market']);
        $fixture = $prediction->fixture;

        $this->interestedUsers($fixture->id, $fixture->league_id, [
            $fixture->home_team_id,
            $fixture->away_team_id,
        ])->each(function (User $user) use ($prediction, $fixture): void {
            if (! $this->access->canAccessPrediction($prediction, $user)) {
                return;
            }

            $user->notify(new PredictionPublishedNotification($prediction));
            SendPushNotificationJob::dispatch($user->id, [
                'title' => 'New Betly prediction',
                'body' => "{$fixture->fixtureLabel()}: {$prediction->outcome_label}",
                'url' => route('predictions.show', $fixture),
                'icon' => asset('favicon.ico'),
            ], 'push_predictions');
        });
    }

    public function settled(Prediction $prediction): void
    {
        $prediction->loadMissing(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result']);
        $fixture = $prediction->fixture;

        $users = $this->interestedUsers($fixture->id, $fixture->league_id, [
            $fixture->home_team_id,
            $fixture->away_team_id,
        ])->merge(
            User::query()
                ->whereHas('savedPredictions', fn (Builder $query) => $query->where('prediction_id', $prediction->id))
                ->get(),
        )->unique('id')->values();

        $users->each(function (User $user) use ($prediction, $fixture): void {
            if (! $this->access->canAccessPrediction($prediction, $user)) {
                return;
            }

            $user->notify(new PredictionSettledNotification($prediction));
            SendPushNotificationJob::dispatch($user->id, [
                'title' => 'Prediction settled',
                'body' => "{$fixture->fixtureLabel()}: ".($prediction->result?->status->label() ?? 'Settled'),
                'url' => route('predictions.show', $fixture),
                'icon' => asset('favicon.ico'),
            ], 'push_results');
        });
    }

    /**
     * @param  array<int, int>  $teamIds
     * @return Collection<int, User>
     */
    private function interestedUsers(int $fixtureId, int $leagueId, array $teamIds): Collection
    {
        return User::query()
            ->where('status', 'active')
            ->with('notificationPreferences')
            ->where(function (Builder $query) use ($fixtureId, $leagueId, $teamIds): void {
                $query->whereHas('watchedFixtures', fn (Builder $fixture) => $fixture->whereKey($fixtureId))
                    ->orWhereHas('follows', function (Builder $follow) use ($leagueId, $teamIds): void {
                        $follow->where(function (Builder $inner) use ($leagueId, $teamIds): void {
                            $inner->where(function (Builder $league) use ($leagueId): void {
                                $league->where('followable_type', League::class)
                                    ->where('followable_id', $leagueId);
                            })->orWhere(function (Builder $team) use ($teamIds): void {
                                $team->where('followable_type', Team::class)
                                    ->whereIn('followable_id', $teamIds);
                            });
                        });
                    });
            })
            ->get();
    }
}
