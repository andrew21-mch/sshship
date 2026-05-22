<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LoginAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $via,
        public string $ip,
        public string $userAgent,
        public string $loggedInAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '['.config('app.name', 'StackPilot').'] New sign-in to your account',
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.login-alert',
            text: 'emails.login-alert-text',
        );
    }
}
