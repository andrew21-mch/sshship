<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WeeklyReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array{
     *   range: array{since: string, until: string},
     *   deployments: array{success:int, failed:int},
     *   monitoring: array{open_incidents:int, alerts_triggered:int, cpu_peak_hourly_max:?float},
     *   links: array{dashboard: string},
     * } $report
     */
    public function __construct(
        public string $subjectLine,
        public array $report,
        public ?string $recipientName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.weekly-report',
            text: 'emails.weekly-report-text',
            with: [
                'recipientName' => $this->recipientName,
                'subject' => $this->subjectLine,
                'preheader' => 'Your weekly monitoring and deploy summary.',
            ],
        );
    }
}

