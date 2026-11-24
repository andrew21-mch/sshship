<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\IssueSslCertificateJob;
use App\Models\AuditLog;
use App\Models\Project;
use App\Rules\DomainNames;
use App\Services\ServerService;
use App\Services\Ssl\SslSetupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SSL from the UI: save domain → DNS pre-check → issue in the background → poll status.
 */
class SslController extends Controller
{
    /** Save the domain/email (if changed) and report whether DNS already points at the server. */
    public function dnsCheck(Request $request, Project $project, SslSetupService $ssl): JsonResponse
    {
        $this->authorizeProjectManage($request, $project);
        $this->saveSettings($request, $project);

        return response()->json($ssl->dnsCheck($project->fresh('server')));
    }

    /** Start certificate issuance in the background. */
    public function setup(Request $request, Project $project, SslSetupService $ssl): JsonResponse
    {
        $this->authorizeProjectManage($request, $project);
        $this->saveSettings($request, $project);
        $project->refresh();

        if (! $project->server) {
            return response()->json(['message' => __('Attach a server to this project first.')], 422);
        }
        if ($ssl->certificateNames($project) === []) {
            return response()->json(['message' => __('Add a domain name (not an IP address) before setting up SSL.')], 422);
        }
        if ($project->ssl_setup_status === 'issuing' && $project->ssl_setup_started_at?->gt(now()->subMinutes(8))) {
            return response()->json(['message' => __('SSL setup is already running for this project.')], 409);
        }

        $this->start($project, $request, false);

        return response()->json($this->statusPayload($project->fresh()), 202);
    }

    public function status(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectView($request, $project);

        return response()->json($this->statusPayload($project));
    }

    /** Read the live certificate's expiry from the server. */
    public function check(Request $request, Project $project, ServerService $serverService, SslSetupService $ssl)
    {
        $this->authorizeProjectView($request, $project);

        $domain = $ssl->certificateNames($project)[0] ?? null;
        if (! $domain || ! $project->server) {
            return response()->json(['error' => __('No domain configured.')], 422);
        }

        $host = escapeshellarg($domain.':443');
        $sni = escapeshellarg($domain);
        $script = "timeout 10 openssl s_client -connect {$host} -servername {$sni} </dev/null 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | sed 's/notAfter=//'";

        try {
            $result = $serverService->execScript($project->server, $script);
            $output = trim($result['output'] ?? '');

            if ($result['ok'] && $output) {
                $expiresAt = \Carbon\Carbon::parse($output);
                $project->update(['ssl_expires_at' => $expiresAt, 'ssl_checked_at' => now()]);
                AuditLog::record('ssl.certificate_checked', $project, ['ok' => true, 'expires_at' => $expiresAt->toDateString()], $request->user());

                return response()->json([
                    'ok' => true,
                    'expires_at' => $expiresAt->toDateString(),
                    'days' => $project->sslDaysRemaining(),
                    'status' => $project->sslStatus(),
                ]);
            }

            $project->update(['ssl_checked_at' => now()]);
            AuditLog::record('ssl.certificate_checked', $project, ['ok' => false], $request->user());

            return response()->json(['ok' => false, 'error' => __('No certificate found on port 443 for :domain.', ['domain' => $domain])]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /** Force a renewal now (same safe background job as setup). */
    public function renew(Request $request, Project $project, SslSetupService $ssl): JsonResponse
    {
        $this->authorizeProjectManage($request, $project);

        if ($ssl->certificateNames($project) === [] || ! $project->server) {
            return response()->json(['message' => __('No domain configured.')], 422);
        }

        $this->start($project, $request, true);

        return response()->json($this->statusPayload($project->fresh()), 202);
    }

    private function saveSettings(Request $request, Project $project): void
    {
        if (! $request->hasAny(['domain', 'email', 'include_www'])) {
            return;
        }
        $request->merge(['domain' => DomainNames::normalize($request->input('domain'))]);
        $data = $request->validate([
            'domain' => ['sometimes', 'required', 'string', 'max:255', new DomainNames()],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'include_www' => ['sometimes', 'boolean'],
        ]);

        $fill = [];
        if (array_key_exists('domain', $data)) {
            $fill['nginx_domain'] = $data['domain'];
        }
        if (array_key_exists('email', $data)) {
            $fill['ssl_email'] = $data['email'] ?: null;
        }
        if ($request->has('include_www')) {
            $fill['ssl_include_www'] = $request->boolean('include_www');
        }
        $project->forceFill($fill)->save();
    }

    private function start(Project $project, Request $request, bool $force): void
    {
        $project->forceFill([
            'ssl_setup_status' => 'issuing',
            'ssl_setup_error' => null,
            'ssl_setup_log' => null,
            'ssl_setup_started_at' => now(),
        ])->save();

        AuditLog::record('ssl.setup_started', $project, ['force_renew' => $force], $request->user());
        IssueSslCertificateJob::dispatch($project->id, $request->user()->id, $force);
    }

    /** @return array<string, mixed> */
    private function statusPayload(Project $project): array
    {
        return [
            'status' => $project->ssl_setup_status ?? ($project->ssl_enabled ? 'active' : 'idle'),
            'error' => $project->ssl_setup_error,
            'log' => $project->ssl_setup_log,
            'domain' => $project->nginx_domain,
            'email' => $project->ssl_email,
            'include_www' => (bool) $project->ssl_include_www,
            'expires_at' => $project->ssl_expires_at?->toDateString(),
            'days' => $project->sslDaysRemaining(),
            'started_at' => $project->ssl_setup_started_at?->toIso8601String(),
        ];
    }
}
