<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\IssueServerDomainCertJob;
use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerCertificate;
use App\Models\ServerDomain;
use App\Rules\DomainNames;
use App\Services\Ssl\DnsResolver;
use App\Services\ServerService;
use App\Services\Ssl\ServerTlsScanner;
use App\Services\Ssl\SslSetupService;
use App\Services\Ssl\SudoShell;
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

    /**
     * One click: (DNS check) → create NGINX site if needed → issue certificate → verify from the internet.
     */
    public function add(Request $request, Server $server, DnsResolver $dns): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        $request->merge(['hostname' => DomainNames::normalize($request->input('hostname'))]);
        $data = $request->validate([
            'hostname' => ['required', 'string', 'max:253', new DomainNames(1)],
            'type' => ['required', 'in:proxy,static'],
            'port' => ['required_if:type,proxy', 'nullable', 'integer', 'min:1', 'max:65535'],
            'root' => ['required_if:type,static', 'nullable', 'string', 'max:255', 'regex:#^/[A-Za-z0-9._/-]+$#', 'not_regex:#\.\.#'],
            'www' => ['sometimes', 'boolean'],
            'force' => ['sometimes', 'boolean'],
        ]);
        $host = $data['hostname'];
        if (filter_var($host, FILTER_VALIDATE_IP) || str_starts_with($host, '*.')) {
            return response()->json(['message' => __('Enter a domain name, not an IP address or wildcard.')], 422);
        }

        // Most failures are DNS: catch them before touching the server.
        if (! $request->boolean('force')) {
            $serverIps = $dns->ips((string) $server->host);
            $hostIps = $dns->ips($host);
            if ($hostIps === [] || array_intersect($hostIps, $serverIps) === []) {
                return response()->json([
                    'message' => $hostIps === []
                        ? __(':host has no A record yet. Add one pointing to :ip, wait a few minutes, then try again.', ['host' => $host, 'ip' => implode(', ', $serverIps) ?: $server->host])
                        : __(':host points to :ips, not this server (:ip). Update the A record, or issue anyway if you use a proxy like Cloudflare.', ['host' => $host, 'ips' => implode(', ', $hostIps), 'ip' => implode(', ', $serverIps) ?: $server->host]),
                    'dns_mismatch' => true,
                ], 422);
            }
        }

        $domain = ServerDomain::query()->firstOrNew(['server_id' => $server->id, 'hostname' => $host]);
        if ($domain->exists && $domain->ssl_status === 'issuing' && $domain->ssl_started_at?->gt(now()->subMinutes(10))) {
            return response()->json(['message' => __('HTTPS setup is already running for this domain.')], 409);
        }
        $domain->forceFill([
            'ssl_status' => 'issuing',
            'ssl_error' => null,
            'ssl_log' => null,
            'ssl_steps' => IssueServerDomainCertJob::plannedSteps(true),
            'ssl_started_at' => now(),
            'verified_public' => null,
        ])->save();

        $site = [
            'type' => $data['type'],
            'port' => (int) ($data['port'] ?? 0),
            'root' => (string) ($data['root'] ?? ''),
            'www' => $request->boolean('www'),
        ];
        AuditLog::record('ssl.server_domain_added', $server, ['hostname' => $host, 'site' => $site], $request->user());
        IssueServerDomainCertJob::dispatch($domain->id, $request->user()->id, false, $site);

        return response()->json(self::payload($domain->fresh()) + [
            'status_url' => route('server-domains.status', $domain),
        ], 202);
    }

    /**
     * Save the sudo password for SSH users whose sudo asks for one. It is tested on the server first
     * and only stored (encrypted) when sudo accepts it. An empty password clears it.
     */
    public function sudoPassword(Request $request, Server $server, ServerService $servers): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $data = $request->validate(['password' => ['nullable', 'string', 'max:255']]);
        $password = (string) ($data['password'] ?? '');

        if ($password === '') {
            $server->forceFill(['sudo_password' => null])->save();
            AuditLog::record('server.sudo_password_cleared', $server, [], $request->user());

            return response()->json(['ok' => true, 'saved' => false, 'message' => __('Sudo password removed.')]);
        }

        try {
            $res = $servers->execScript($server, SudoShell::testScript($password), 30);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => __('Could not reach the server: :error', ['error' => $e->getMessage()])], 422);
        }
        $out = (string) ($res['output'] ?? '');
        if (! str_contains($out, 'SSHSHIP_SUDO_OK')) {
            preg_match('/SSHSHIP_ERROR=(\w+)/', $out, $m);

            return response()->json([
                'ok' => false,
                'message' => app(SslSetupService::class)->explain($m[1] ?? 'sudo_password_wrong', $out),
            ], 422);
        }

        $server->forceFill(['sudo_password' => $password])->save();
        AuditLog::record('server.sudo_password_saved', $server, [], $request->user()); // never the value

        return response()->json(['ok' => true, 'saved' => true, 'message' => __('Sudo works for :user. Password saved (encrypted).', ['user' => $server->ssh_user])]);
    }

    /** Delete a certbot certificate that no NGINX site uses. */
    public function destroyCertificate(Request $request, ServerCertificate $serverCertificate, ServerService $servers, SslSetupService $ssl, ServerTlsScanner $scanner): JsonResponse
    {
        $cert = $serverCertificate;
        $server = $cert->server;
        $this->authorizeServerManage($request, $server);

        if ($cert->in_use) {
            return response()->json([
                'ok' => false,
                'message' => __('This certificate is used by :files. Remove it from those NGINX sites first.', ['files' => implode(', ', (array) $cert->used_by)]),
            ], 409);
        }
        if (! ServerCertificate::validName($cert->name)) {
            return response()->json(['ok' => false, 'message' => __('Invalid certificate name.')], 422);
        }

        try {
            $res = $servers->execScript($server, $ssl->deleteScript($cert->name, $server->sudo_password), 90);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => __('Could not reach the server: :error', ['error' => $e->getMessage()])], 422);
        }
        $out = (string) ($res['output'] ?? '');
        if (! str_contains($out, 'SSHSHIP_DELETED=1')) {
            preg_match('/SSHSHIP_ERROR=(\w+)/', $out, $m);

            return response()->json([
                'ok' => false,
                'code' => $m[1] ?? null,
                'message' => $ssl->explain($m[1] ?? 'certbot_delete_failed', $out),
                'output' => trim(preg_replace('/^SSHSHIP_[A-Z_]+(=.*)?$\R?/m', '', $out) ?? $out),
            ], 422);
        }

        AuditLog::record('ssl.certificate_deleted', $server, ['name' => $cert->name, 'domains' => $cert->domains], $request->user());
        $cert->delete();
        $scanner->scan($server);

        return response()->json(['ok' => true, 'message' => __('Certificate :name deleted.', ['name' => $cert->name])]);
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
            'ssl_log' => null,
            'ssl_steps' => IssueServerDomainCertJob::plannedSteps(false),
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
            'steps' => $d->ssl_steps ?? [],
            'started_at' => $d->ssl_started_at?->toIso8601String(),
            'now' => now()->toIso8601String(),
            'url' => 'https://'.$d->hostname,
            'ssh_user' => $d->server?->ssh_user,
            'sudo_password_set' => filled($d->server?->sudo_password),
            'sudo_url' => $d->server ? route('servers.sudo-password', $d->server) : null,
        ];
    }
}
