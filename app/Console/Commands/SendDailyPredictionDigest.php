<?php

namespace App\Console\Commands;

use App\Models\Prediction;
use App\Models\User;
use App\Notifications\DailyPredictionDigestNotification;
use App\Services\Billing\PlanAccessService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('notifications:send-daily-prediction-digest {--force : Ignore the configured local digest hour}')]
#[Description('Send recommended prediction digests at each user’s local digest hour.')]
class SendDailyPredictionDigest extends Command
{
    public function handle(PlanAccessService $access): int
    {
        $users = User::query()
            ->where('status', 'active')
            ->whereHas('notificationPreferences', fn (Builder $query) => $query->where('email_digest', true))
            ->with(['notificationPreferences', 'followedTeams:id', 'followedLeagues:id', 'watchedFixtures:id']);

        $sent = 0;

        $users->chunkById(100, function ($users) use (&$sent, $access): void {
            foreach ($users as $user) {
                $timezone = $user->timezone ?: (string) config('app.timezone');

                if (! $this->option('force') && now($timezone)->hour !== $user->notificationPreferences->digest_hour) {
                    continue;
                }

                $teamIds = $user->followedTeams->modelKeys();
                $leagueIds = $user->followedLeagues->modelKeys();
                $fixtureIds = $user->watchedFixtures->modelKeys();

                if ($teamIds === [] && $leagueIds === [] && $fixtureIds === []) {
                    continue;
                }

                $predictions = Prediction::query()
                    ->recommended()
                    ->whereHas('fixture', function (Builder $query) use ($teamIds, $leagueIds, $fixtureIds): void {
                        $query->where('kickoff_at', '>=', now())
                            ->where(function (Builder $match) use ($teamIds, $leagueIds, $fixtureIds): void {
                                if ($fixtureIds !== []) {
                                    $match->orWhereIn('id', $fixtureIds);
                                }

                                if ($leagueIds !== []) {
                                    $match->orWhereIn('league_id', $leagueIds);
                                }

                                if ($teamIds !== []) {
                                    $match->orWhereIn('home_team_id', $teamIds)
                                        ->orWhereIn('away_team_id', $teamIds);
                                }
                            });
                    })
                    ->with(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market'])
                    ->join('fixtures', 'predictions.fixture_id', '=', 'fixtures.id')
                    ->orderBy('fixtures.kickoff_at')
                    ->select('predictions.*')
                    ->limit(30)
                    ->get();

                $predictions = $access->accessiblePredictions($predictions, $user);

                if ($predictions->isEmpty()) {
                    continue;
                }

                $user->notify(new DailyPredictionDigestNotification($predictions));
                $sent++;
            }
        });

        $this->info("Sent {$sent} prediction digest notifications.");

        return self::SUCCESS;
    }
}
