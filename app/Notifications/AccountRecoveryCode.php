<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountRecoveryCode extends Notification
{
    use Queueable;

    public function __construct(public readonly string $code, public readonly string $token) {}

    public function via(object $notifiable): string
    {
        return 'mail';
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        return (new MailMessage)
            ->subject('Reset your password')
            ->line('You are receiving this email because we received a password reset request for your account.')
            ->action('Reset Password', $url)
            ->line('One-time verification code: '.$this->code)
            ->line('This code expires in 10 minutes.')
            ->line('If you did not request a password reset, no action is required.');
    }
}
