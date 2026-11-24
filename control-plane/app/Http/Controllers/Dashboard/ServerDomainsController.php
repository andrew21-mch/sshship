<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\IssueServerDomainCertJob;
use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerDomain;
use App\Services\Ssl\ServerTlsScanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HTTPS for hostnames found on a server, whether or not they belong to a project. */
class ServerDomainsController extends Controller
{
    /** Scan now (synchronous so the page can show the result right away). */
    public function scan(Request $request, Server $server, ServerTlsScanner $scanner)
    {
        $this->authorizeServerOperate($request, $server);
        $result = $scanner->scan($server);

        if ($request->expectsJson()) {
            return response()->json($result, $result['ok'] ? 200 : 422);
        }

        return back()->with(
            $result['ok'] ? 'status' : 'error',
            $result['ok']
                ? __(':count domain(s) found on :server.', ['count' => $result['count'], 'server' => $server->name])
                : __('Scan failed: :error', ['error' => $result['message'] ?? ''])
        );
    }

    public function enable(Request $request, ServerDomain $serverDomain): JsonResponse
    {
        return $this->start($request, $serverDomain, false);
    }

    public function renew(Request $request, ServerDomain $serverDomain): JsonResponse
    {
        return $this->start($request, $serverDomain, true);
    }

    public function status(Request $request, ServerDomain $serverDomain): JsonResponse
    {
        $this->authorizeServerView($request, $serverDomain->server);

        return response()->json(self::payload($serverDomain));
    }

    private function start(Request $request, ServerDomain $domain, bool $force): JsonResponse
    {
        $this->authorizeServerManage($request, $domain->server);

        if ($domain->ssl_status === 'issuing' && $domain->ssl_started_at?->gt(now()->subMinutes(10))) {
            return response()->json(['message' => __('HTTPS setup is already running for this domain.')], 409);
        }

        $domain->forceFill([
            'ssl_status' => 'issuing',
            'ssl_error' => null,
            'ssl_started_at' => now(),
            'verified_public' => null,
        ])->save();
        AuditLog::record('ssl.server_domain_started', $domain->server, ['hostname' => $domain->hostname, 'force' => $force], $request->user());
        IssueServerDomainCertJob::dispatch($domain->id, $request->user()->id, $force);

        return response()->json(self::payload($domain->fresh()), 202);
    }

    /** @return array<string, mixed> */
    public static function payload(ServerDomain $d): array
    {
        return [
            'id' => $d->id,
            'hostname' => $d->hostname,
            'state' => $d->state(),
            'expires_at' => $d->certificate_expires_at?->toDateString(),
            'days' => $d->daysLeft(),
            'issuer' => $d->certificate_issuer,
            'verified_public' => $d->verified_public,
            'error' => $d->ssl_error,
            'log' => $d->ssl_log,
        ];
    }
}
