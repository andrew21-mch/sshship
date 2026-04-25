<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use App\Models\Team;
use Dompdf\Dompdf;

class ReceiptPdfRenderer
{
    /**
     * @return array{ok: bool, pdf?: string, message?: string}
     */
    public function render(Team $team, BillingPayment $payment): array
    {
        if (! class_exists(Dompdf::class)) {
            return [
                'ok' => false,
                'message' => 'PDF renderer (dompdf) is not installed on this server.',
            ];
        }

        $html = view('billing.receipt-pdf', [
            'team' => $team,
            'payment' => $payment,
        ])->render();

        $dompdf = new Dompdf([
            'isRemoteEnabled' => false,
        ]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return [
            'ok' => true,
            'pdf' => (string) $dompdf->output(),
        ];
    }
}

