<?php

namespace App\Mail;

use App\Models\BillingPayment;
use App\Models\Team;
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
        );
    }
}

