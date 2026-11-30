<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountLocked extends Notification
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly int $linkMinutes) {}

    public function via(object $notifiable): string
    {
        return 'mail';
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your account is temporarily locked')
            ->line('Your account was locked after 5 failed sign-in attempts.')
            ->action('Unlock Account', $this->url)
            ->line('Clicking the link verifies your email address and unlocks your account.')
            ->line('This link expires in '.$this->linkMinutes.' minutes and can be used once.')
            ->line('If this was not you, reset your password immediately.');
    }
}
