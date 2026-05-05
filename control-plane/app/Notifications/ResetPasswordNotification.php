<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends BaseResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('Reset your password | '.config('app.name', 'sshship'))
            ->view('emails.auth.reset-password', [
                'recipientName' => $notifiable?->name ?? null,
                'resetUrl' => $resetUrl,
                'expireMinutes' => $minutes,
            ])
            ->text('emails.auth.reset-password-text', [
                'recipientName' => $notifiable?->name ?? null,
                'resetUrl' => $resetUrl,
                'expireMinutes' => $minutes,
            ]);
    }
}

