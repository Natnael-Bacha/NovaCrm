<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class TwoFactorAuthenticationChanged extends Notification
{
    use Queueable;

    public function __construct(public readonly bool $enabled) {}

    public function via(object $notifiable): string
    {
        return 'mail';
    }

    public function toMail(User $notifiable): MailMessage
    {
        $status = $this->enabled ? 'enabled' : 'disabled';

        return (new MailMessage)
            ->subject("Two-factor authentication {$status}")
            ->line("Two-factor authentication was {$status} for your account.")
            ->line('If you did not make this change, reset your password and contact support immediately.');
    }
}
