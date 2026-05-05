<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;

class VerifyEmailNotification extends BaseVerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $verifyUrl = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject('Verify your email | '.config('app.name', 'sshship'))
            ->view('emails.auth.verify-email', [
                'recipientName' => $notifiable?->name ?? null,
                'verifyUrl' => $verifyUrl,
            ])
            ->text('emails.auth.verify-email-text', [
                'recipientName' => $notifiable?->name ?? null,
                'verifyUrl' => $verifyUrl,
            ]);
    }
}

