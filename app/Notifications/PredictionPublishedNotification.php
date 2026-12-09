<?php

namespace App\Notifications;

use App\Models\Prediction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PredictionPublishedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Prediction $prediction) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        $preferences = $notifiable->notificationPreferences;

        if (($preferences?->email_predictions ?? true) && $notifiable->hasVerifiedEmail()) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->prediction->loadMissing(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market']);
        $fixture = $this->prediction->fixture;

        return (new MailMessage)
            ->subject('A new prediction is available')
            ->greeting("Hello {$notifiable->name},")
            ->line("{$fixture->fixtureLabel()}: {$this->prediction->outcome_label}")
            ->line("Model probability: {$this->prediction->probability}%")
            ->action('View prediction', route('predictions.show', $fixture));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $this->prediction->loadMissing(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market']);
        $fixture = $this->prediction->fixture;

        return [
            'type' => 'prediction_published',
            'prediction_id' => $this->prediction->id,
            'fixture_id' => $fixture->id,
            'fixture' => $fixture->fixtureLabel(),
            'league' => $fixture->league->name,
            'market' => $this->prediction->market->name,
            'outcome' => $this->prediction->outcome_label,
            'probability' => (float) $this->prediction->probability,
            'confidence' => $this->prediction->confidence->value,
            'kickoff_at' => $fixture->kickoff_at->toIso8601String(),
            'url' => route('predictions.show', $fixture),
        ];
    }
}
