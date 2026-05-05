<?php

namespace App\Mail;

use App\Models\Team;
use App\Models\TeamMember;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TeamInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Team $team,
        public TeamMember $member,
        public string $roleLabel,
        public ?string $recipientName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: sprintf('You are invited to join %s on sshship', $this->team->name),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.team-invitation',
            text: 'emails.team-invitation-text',
            with: [
                'recipientName' => $this->recipientName,
            ],
        );
    }
}
