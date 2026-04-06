<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Project;
use App\Services\ServerService;
use Illuminate\Http\Request;

class SslController extends Controller
{
    public function check(Request $request, Project $project, ServerService $serverService)
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $domain = trim($project->nginx_domain ?? '');
        if (! $domain) {
            return response()->json(['error' => 'No domain configured.'], 422);
        }

        $script = <<<BASH
timeout 10 openssl s_client -connect {$domain}:443 -servername {$domain} </dev/null 2>/dev/null \
  | openssl x509 -noout -enddate 2>/dev/null \
  | sed 's/notAfter=//'
BASH;

        try {
            $result = $serverService->execScript($project->server, $script);
            $output = trim($result['output'] ?? '');

            if ($result['ok'] && $output) {
                $expiresAt = \Carbon\Carbon::parse($output);
                $project->update([
                    'ssl_expires_at' => $expiresAt,
                    'ssl_checked_at' => now(),
                ]);
                AuditLog::record('ssl.certificate_checked', $project, [
                    'ok'         => true,
                    'expires_at' => $expiresAt->toDateString(),
                ], $request->user());

                return response()->json([
                    'ok'          => true,
                    'expires_at'  => $expiresAt->toDateString(),
                    'days'        => $project->sslDaysRemaining(),
                    'status'      => $project->sslStatus(),
                ]);
            }

            $project->update(['ssl_checked_at' => now()]);
            AuditLog::record('ssl.certificate_checked', $project, ['ok' => false], $request->user());

            return response()->json(['ok' => false, 'error' => 'Could not parse certificate.']);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function renew(Request $request, Project $project, ServerService $serverService)
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $domain = trim($project->nginx_domain ?? '');
        $email  = trim($project->ssl_email ?? '');

        if (! $domain) {
            return response()->json(['error' => 'No domain configured.'], 422);
        }

        $emailFlag = $email ? "--email {$email}" : '--register-unsafely-without-email';

        $script = <<<BASH
certbot renew --cert-name {$domain} --non-interactive 2>&1 || \
certbot --nginx -d {$domain} {$emailFlag} --agree-tos --non-interactive 2>&1
BASH;

        try {
            $result = $serverService->execScript($project->server, $script);
            AuditLog::record('ssl.certificate_renewed', $project, [
                'ok' => (bool) ($result['ok'] ?? false),
            ], $request->user());

            return response()->json([
                'ok'     => $result['ok'],
                'output' => $result['output'] ?? $result['message'] ?? '',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }
}
