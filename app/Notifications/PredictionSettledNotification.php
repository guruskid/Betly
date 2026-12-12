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
        $this->prediction->load(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result']);
        $fixture = $this->prediction->fixture;
        $result = $this->prediction->result;
        $status = $result?->status->label() ?? 'Settled';
        $subjectStatus = $result?->status->value ?? 'settled';
        $scoreline = $fixture->scoreline();

        $message = (new MailMessage)
            ->subject("Prediction {$subjectStatus}: {$fixture->fixtureLabel()}")
            ->greeting("Hello {$notifiable->name},")
            ->line("The **{$fixture->league->name}** prediction has been settled.")
            ->line("**Match:** {$fixture->fixtureLabel()}");

        if ($scoreline !== null) {
            $message->line("**Final score:** {$scoreline}");
        }

        $message->line("**Pick:** {$this->prediction->market->name} — {$this->prediction->outcome_label}")
            ->line("**Result:** {$status}");

        if ($result?->actual_outcome) {
            $message->line("**Winning outcome:** {$result->actual_outcome}");
        }

        return $message
            ->action('See the result', route('predictions.show', $fixture))
            ->salutation('— The Betly team');
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $this->prediction->load(['fixture.league', 'fixture.homeTeam', 'fixture.awayTeam', 'market', 'result']);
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
