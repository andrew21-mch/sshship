<?php

namespace App\Mail;

use App\Models\DatabaseBackup;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DatabaseBackupNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public DatabaseBackup $backup,
        public bool $success,
        public ?string $recipientName = null,
    ) {}

    public function envelope(): Envelope
    {
        $this->backup->loadMissing('project', 'server');

        return new Envelope(
            subject: sprintf(
                '[%s] Database backup %s',
                $this->backup->name,
                $this->success ? 'succeeded' : 'failed'
            ),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.database-backup-notification',
            text: 'emails.database-backup-notification-text',
            with: [
                'recipientName' => $this->recipientName,
            ],
        );
    }
}
