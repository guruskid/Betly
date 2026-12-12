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
        $timezone = $notifiable->timezone ?: (string) config('app.timezone');
        $kickoff = $fixture->kickoff_at->copy()->timezone($timezone);
        $probability = number_format((float) $this->prediction->probability, 1);
        $confidence = $this->prediction->confidence?->label();

        return (new MailMessage)
            ->subject("New prediction: {$fixture->fixtureLabel()}")
            ->greeting("Hello {$notifiable->name},")
            ->line("A new **{$this->prediction->market->name}** prediction is ready for **{$fixture->league->name}**.")
            ->line("**Match:** {$fixture->fixtureLabel()}")
            ->line("**Kick-off:** {$kickoff->format('D, j M Y · H:i T')}")
            ->line("**Pick:** {$this->prediction->outcome_label}")
            ->line("**Model probability:** {$probability}%".($confidence ? " ({$confidence} confidence)" : ''))
            ->line('Probabilities are estimates from our model, not guarantees. Only stake what you can afford to lose.')
            ->action('View the full analysis', route('predictions.show', $fixture))
            ->salutation('— The Betly team');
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
