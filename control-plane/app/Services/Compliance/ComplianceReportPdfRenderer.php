<?php

namespace App\Services\Compliance;

use App\Models\ComplianceScan;
use App\Models\Project;
use Dompdf\Dompdf;

class ComplianceReportPdfRenderer
{
    /**
     * @return array{ok: bool, pdf?: string, message?: string}
     */
    public function render(Project $project, ComplianceScan $scan): array
    {
        if (! class_exists(Dompdf::class)) {
            return [
                'ok' => false,
                'message' => 'PDF renderer (dompdf) is not installed on this server.',
            ];
        }

        $html = view('projects.compliance.report-pdf', [
            'project' => $project,
            'scan' => $scan,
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

