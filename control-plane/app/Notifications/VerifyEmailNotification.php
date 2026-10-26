<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmailNotification extends BaseVerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $verifyUrl = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject('Verify your email | '.config('app.name', 'sshship'))
            ->view('emails.auth.verify-email', [
                'verifyUrl' => $verifyUrl,
            ])
            ->text('emails.auth.verify-email-text', [
                'verifyUrl' => $verifyUrl,
            ]);
    }
}
