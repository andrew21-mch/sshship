<?php

namespace App\Mail;

use App\Models\BillingPayment;
use App\Models\Team;
use App\Services\Billing\ReceiptPdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BillingPaymentReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Team $team,
        public BillingPayment $payment,
        public ?string $recipientName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: sprintf('Payment receipt — %s (%s)', $this->team->name, strtoupper((string) $this->payment->provider)),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.billing-payment-receipt',
            text: 'emails.billing-payment-receipt-text',
            with: [
                'recipientName' => $this->recipientName,
            ],
        );
    }

    public function build()
    {
        // Attach a PDF receipt when dompdf is installed; otherwise email still includes a download link.
        try {
            $renderer = app(ReceiptPdfRenderer::class);
            $res = $renderer->render($this->team, $this->payment);
            if (($res['ok'] ?? false) && is_string($res['pdf'] ?? null)) {
                $this->attachData((string) $res['pdf'], "sshship-receipt-{$this->payment->id}.pdf", [
                    'mime' => 'application/pdf',
                ]);
            }
        } catch (\Throwable $e) {
            // non-fatal
        }

        return $this;
    }
}

