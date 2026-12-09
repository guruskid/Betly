<?php

namespace App\Notifications;

use App\Models\Prediction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PredictionSettledNotification extends Notification implements ShouldQueue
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

        if (($preferences?->email_results ?? true) && $notifiable->hasVerifiedEmail()) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->prediction->loadMissing(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result']);
        $fixture = $this->prediction->fixture;
        $status = $this->prediction->result?->status->label() ?? 'Settled';

        return (new MailMessage)
            ->subject("Prediction settled: {$status}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$fixture->fixtureLabel()}: {$this->prediction->outcome_label}")
            ->line("Result: {$status}")
            ->action('View result', route('predictions.show', $fixture));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $this->prediction->loadMissing(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result']);
        $fixture = $this->prediction->fixture;

        return [
            'type' => 'prediction_settled',
            'prediction_id' => $this->prediction->id,
            'fixture_id' => $fixture->id,
            'fixture' => $fixture->fixtureLabel(),
            'league' => $fixture->league->name,
            'market' => $this->prediction->market->name,
            'outcome' => $this->prediction->outcome_label,
            'status' => $this->prediction->result?->status->value,
            'actual_outcome' => $this->prediction->result?->actual_outcome,
            'scoreline' => $fixture->scoreline(),
            'url' => route('predictions.show', $fixture),
        ];
    }
}
