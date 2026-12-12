<?php

namespace App\Notifications;

use App\Models\Prediction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class DailyPredictionDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var Collection<int, Prediction> */
    public Collection $predictions;

    /**
     * @param  Collection<int, Prediction>  $predictions
     */
    public function __construct(Collection $predictions)
    {
        $this->predictions = $predictions;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        $preferences = $notifiable->notificationPreferences;

        if (($preferences?->email_digest ?? true) && $notifiable->hasVerifiedEmail()) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $timezone = $notifiable->timezone ?: (string) config('app.timezone');
        $today = now($timezone)->format('D, j M Y');
        $shown = $this->predictions->take(10);

        $message = (new MailMessage)
            ->subject("Your Betly digest — {$today}")
            ->greeting("Hello {$notifiable->name},")
            ->line('Here are the predictions for the teams, leagues and matches you follow, ordered by kick-off:');

        foreach ($shown as $prediction) {
            $prediction->loadMissing(['fixture.homeTeam', 'fixture.awayTeam', 'market']);
            $fixture = $prediction->fixture;
            $kickoff = $fixture->kickoff_at->copy()->timezone($timezone);
            $probability = number_format((float) $prediction->probability, 1);

            $message->line(
                "**{$fixture->fixtureLabel()}** — {$prediction->market->name}: {$prediction->outcome_label}"
                ." ({$probability}%) · {$kickoff->format('D, j M · H:i T')}",
            );
        }

        if ($this->predictions->count() > $shown->count()) {
            $message->line('There are more matches on your dashboard than we can fit in this email.');
        }

        return $message
            ->line('Model probabilities are estimates, not guarantees. Only stake what you can afford to lose.')
            ->action('Browse upcoming predictions', route('predictions.index'))
            ->salutation('— The Betly team');
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'daily_prediction_digest',
            'count' => $this->predictions->count(),
            'predictions' => $this->predictions
                ->take(20)
                ->map(function (Prediction $prediction): array {
                    $prediction->loadMissing(['fixture.homeTeam', 'fixture.awayTeam', 'market']);

                    return [
                        'prediction_id' => $prediction->id,
                        'fixture_id' => $prediction->fixture_id,
                        'fixture' => $prediction->fixture->fixtureLabel(),
                        'market' => $prediction->market->name,
                        'outcome' => $prediction->outcome_label,
                        'probability' => (float) $prediction->probability,
                        'kickoff_at' => $prediction->fixture->kickoff_at->toIso8601String(),
                        'url' => route('predictions.show', $prediction->fixture),
                    ];
                })
                ->values()
                ->all(),
            'url' => route('predictions.index'),
        ];
    }
}
