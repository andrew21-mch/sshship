<?php

namespace App\Mail;

use App\Models\SupportTicket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SupportTicketReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public SupportTicket $ticket,
        public string $body,
        public string $threadUrl,
        public int $attachmentCount = 0,
        public ?string $recipientName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[sshship] Reply: {$this->ticket->subject}");
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.support.ticket-reply',
            text: 'emails.support.ticket-reply-text',
            with: [
                'recipientName' => $this->recipientName,
            ],
        );
    }
}

