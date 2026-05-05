<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InfraDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{server:string, kind:string, lines:list<string>}>  $items
     */
    public function __construct(
        public string $generatedAt,
        public array $items,
        public ?string $recipientName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '⚠ sshship infra alerts summary',
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.infra-digest',
            text: 'emails.infra-digest-text',
            with: [
                'recipientName' => $this->recipientName,
                'subject' => '⚠ sshship infra alerts summary',
                'preheader' => 'Infra alerts grouped by server.',
            ],
        );
    }
}

