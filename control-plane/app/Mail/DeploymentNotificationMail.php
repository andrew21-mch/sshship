<?php

namespace App\Mail;

use App\Models\Deployment;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DeploymentNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Project $project,
        public Deployment $deployment,
        public bool $success,
        public ?string $recipientName = null,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = $this->success ? '✅' : '❌';
        return new Envelope(
            subject: sprintf('%s [%s] Deployment #%d %s', $prefix, $this->project->name, $this->deployment->id, $this->success ? 'succeeded' : 'failed'),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.deployment-notification',
            text: 'emails.deployment-notification-text',
            with: [
                'recipientName' => $this->recipientName,
            ],
        );
    }
}

