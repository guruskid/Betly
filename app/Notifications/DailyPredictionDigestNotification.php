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
        $message = (new MailMessage)
            ->subject('Your daily prediction digest')
            ->greeting("Hello {$notifiable->name},")
            ->line('Here are the recommended predictions matching your follows and watchlist:');

        foreach ($this->predictions->take(10) as $prediction) {
            $prediction->loadMissing(['fixture.homeTeam', 'fixture.awayTeam']);
            $message->line(
                $prediction->fixture->fixtureLabel().' — '.$prediction->outcome_label
                .' ('.number_format((float) $prediction->probability, 1).'%)',
            );
        }

        return $message->action('Browse upcoming predictions', route('predictions.index'));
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
