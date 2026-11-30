<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PasswordChangeCode extends Notification
{
    use Queueable;

    public function __construct(public readonly string $code, public readonly int $expiryMinutes) {}

    public function via(object $notifiable): string
    {
        return 'mail';
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your password change')
            ->line('We received a request to change your password.')
            ->line('Use this one-time code to confirm it was you:')
            ->line($this->code)
            ->line("This code expires in {$this->expiryMinutes} minutes.")
            ->line('If you did not request this change, contact support immediately.');
    }
}
