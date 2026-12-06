<?php

namespace App\Notifications;

use App\Models\SecurityAlert;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SecurityAlertNotification extends Notification
{
    public function __construct(
        private readonly SecurityAlert $alert,
        public readonly bool $escalation = false,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = ($this->escalation ? 'Escalation: ' : '')
            .$this->alert->severity.' security alert: '.$this->alert->title;
        $message = (new MailMessage)
            ->subject($subject)
            ->greeting('Security alert')
            ->line($this->alert->summary)
            ->line('Occurrences: '.$this->alert->occurrence_count)
            ->line('Status: '.$this->alert->status);

        foreach ($this->alert->metadata ?? [] as $key => $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $message->line(str($key)->headline().': '.$value);
            }
        }

        return $message
            ->action('Open security dashboard', route('adminDashboard').'#security-alerts')
            ->line('Acknowledge this alert in the dashboard to stop 15-minute reminders.')
            ->line('Review the audit log, contain the issue, and resolve the alert only after mitigation is verified.')
            ->line('If containment is not possible, escalate immediately to your security or operations lead.');
    }
}
