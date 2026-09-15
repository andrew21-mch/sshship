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
        $n = count($this->items);
        $suffix = $n === 1 ? '1 issue' : "{$n} issues";

        return new Envelope(
            subject: "⚠ sshship alerts summary ({$suffix})",
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.infra-digest',
            text: 'emails.infra-digest-text',
            with: [
                'recipientName' => $this->recipientName,
                'subject' => '⚠ sshship alerts summary',
                'preheader' => 'Alerts from your servers, grouped together.',
            ],
        );
    }
}

