<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\RunComplianceScanJob;
use App\Models\ComplianceScan;
use App\Models\Project;
use App\Services\Compliance\ComplianceReportPdfRenderer;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectComplianceController extends Controller
{
    public function index(Request $request, Project $project)
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $limits = PlanLimits::forProject($project);
        if ($limits->cannot('compliance_scanning')) {
            return redirect()->route('pricing')->with('plan_error', $limits->upgradeMessage('compliance_scanning'));
        }

        $scans = ComplianceScan::query()
            ->where('project_id', $project->id)
            ->orderByDesc('id')
            ->withCount(['items', 'violations'])
            ->paginate(20);

        $latest = $scans->first();
        if ($latest) {
            $latest->load(['items' => fn ($q) => $q->orderByDesc('is_flagged')->orderBy('ecosystem')->orderBy('name')->limit(1000)]);
        }

        return view('projects.compliance.index', [
            'title' => $project->name.' · Compliance',
            'project' => $project,
            'scans' => $scans,
            'latest' => $latest,
            'limits' => $limits,
        ]);
    }

    public function show(Request $request, Project $project, ComplianceScan $scan)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if((int) $scan->project_id !== (int) $project->id, 404);

        $limits = PlanLimits::forProject($project);
        if ($limits->cannot('compliance_scanning')) {
            return redirect()->route('pricing')->with('plan_error', $limits->upgradeMessage('compliance_scanning'));
        }

        $scan->load([
            'items' => fn ($q) => $q->orderByDesc('is_flagged')->orderBy('ecosystem')->orderBy('name'),
            'violations' => fn ($q) => $q->orderByRaw("case severity when 'high' then 1 when 'warn' then 2 else 3 end")->orderBy('id'),
        ]);

        return view('projects.compliance.show', [
            'title' => $project->name.' · Compliance · Scan #'.$scan->id,
            'project' => $project,
            'scan' => $scan,
            'limits' => $limits,
        ]);
    }

    public function run(Request $request, Project $project): RedirectResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $limits = PlanLimits::forProject($project);
        if ($limits->cannot('compliance_scanning')) {
            return back()->with('plan_error', $limits->upgradeMessage('compliance_scanning'));
        }

        $scan = ComplianceScan::query()->create([
            'user_id' => $request->user()->id,
            'team_id' => $project->team_id,
            'project_id' => $project->id,
            'server_id' => $project->server_id,
            'status' => 'queued',
        ]);

        RunComplianceScanJob::dispatch($scan->id);

        return back()->with('status', 'Compliance scan queued. This can take a minute.');
    }

    public function exportJson(Request $request, Project $project, ComplianceScan $scan): Response
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if((int) $scan->project_id !== (int) $project->id, 404);

        $limits = PlanLimits::forProject($project);
        abort_if($limits->cannot('compliance_scanning'), 403);

        $scan->load(['items', 'violations']);

        $payload = [
            'scan' => $scan->only([
                'id',
                'status',
                'message',
                'packages_total',
                'packages_unknown_license',
                'packages_flagged',
                'started_at',
                'finished_at',
                'created_at',
            ]),
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'deploy_path' => $project->deploy_path,
                'server_id' => $project->server_id,
            ],
            'items' => $scan->items->map(fn ($i) => $i->only([
                'ecosystem',
                'name',
                'version',
                'license',
                'license_source',
                'homepage',
                'repository',
                'path',
                'is_flagged',
                'flag_reason',
            ]))->values(),
            'violations' => $scan->violations->map(fn ($v) => $v->only([
                'rule',
                'severity',
                'message',
                'item_id',
            ]))->values(),
        ];

        return response(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="compliance-scan-'.$scan->id.'.json"',
        ]);
    }

    public function reportHtml(Request $request, Project $project, ComplianceScan $scan): Response
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if((int) $scan->project_id !== (int) $project->id, 404);

        $limits = PlanLimits::forProject($project);
        abort_if($limits->cannot('compliance_scanning'), 403);

        $scan->load([
            'items' => fn ($q) => $q->orderByDesc('is_flagged')->orderBy('ecosystem')->orderBy('name'),
            'violations',
        ]);

        $html = view('projects.compliance.report', [
            'project' => $project,
            'scan' => $scan,
        ])->render();

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function reportPdf(Request $request, Project $project, ComplianceScan $scan, ComplianceReportPdfRenderer $pdf): Response|StreamedResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if((int) $scan->project_id !== (int) $project->id, 404);

        $limits = PlanLimits::forProject($project);
        abort_if($limits->cannot('compliance_scanning'), 403);

        $scan->load([
            'items' => fn ($q) => $q->orderByDesc('is_flagged')->orderBy('ecosystem')->orderBy('name'),
            'violations',
        ]);

        $filename = sprintf('sshship-compliance-scan-%d.pdf', $scan->id);

        $rendered = $pdf->render($project, $scan);
        if (! ($rendered['ok'] ?? false) || ! is_string($rendered['pdf'] ?? null)) {
            // Fallback: render HTML with a helpful message (should only happen if dompdf not installed).
            $html = view('projects.compliance.report', [
                'project' => $project,
                'scan' => $scan,
                'pdfError' => $rendered['message'] ?? 'PDF renderer unavailable.',
            ])->render();

            return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        $bytes = (string) $rendered['pdf'];

        return response()->streamDownload(
            static function () use ($bytes): void {
                echo $bytes;
            },
            $filename,
            ['Content-Type' => 'application/pdf']
        );
    }
}

