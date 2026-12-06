<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApiResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token)
    {
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expireMinutes = (int) config('auth.passwords.users.expire', 60);
        $appName = (string) config('app.name', 'PPN');

        return (new MailMessage)
            ->subject($appName.' — Password Reset Token')
            ->line('You are receiving this email because a password reset was requested for your private account.')
            ->line('Reset Token: '.$this->token)
            ->line('Submit this token along with your email and new password to POST /api/v1/auth/reset-password.')
            ->line("This password reset token will expire in {$expireMinutes} minutes.")
            ->line('If you did not request a password reset, no further action is required.');
    }
}
