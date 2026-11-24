<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\InAppNotification;
use App\Models\ServerDomain;
use App\Models\User;
use App\Services\Ssl\NginxSiteBuilder;
use App\Services\Ssl\ServerTlsScanner;
use App\Services\Ssl\SslSetupService;
use App\Services\ServerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Enable/renew HTTPS for a hostname found on a server (project or not), then re-scan the server
 * and confirm https://hostname answers from the internet.
 */
class IssueServerDomainCertJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 480;

    public function __construct(
        public int $serverDomainId,
        public ?int $actorId = null,
        public bool $forceRenew = false,
        /** When set, create an NGINX site first: ['type' => 'proxy'|'static', 'port' => int, 'root' => string, 'www' => bool] */
        public ?array $site = null,
    ) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        $serverId = ServerDomain::query()->whereKey($this->serverDomainId)->value('server_id') ?? 0;

        // One certbot run per server at a time (certbot itself takes a lock).
        return [(new WithoutOverlapping('certbot-server:'.$serverId))->releaseAfter(20)->expireAfter($this->timeout + 60)];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function handle(SslSetupService $ssl, ServerService $servers, ServerTlsScanner $scanner, NginxSiteBuilder $sites): void
    {
        $domain = ServerDomain::query()->with('server')->find($this->serverDomainId);
        if (! $domain || ! $domain->server) {
            return;
        }

        $names = $this->names($domain);
        $email = $this->actorId ? User::query()->whereKey($this->actorId)->value('email') : null;
        $siteLog = '';

        // One-click "add domain": make sure NGINX has a site for it before asking for a certificate.
        if ($this->site !== null) {
            try {
                $res = $servers->execScript($domain->server, $sites->script($names, $this->site), 240);
            } catch (\Throwable $e) {
                $this->finish($domain, false, __('Could not reach the server: :error', ['error' => $e->getMessage()]), '');

                return;
            }
            $siteLog = (string) ($res['output'] ?? '')."\n";
            if (! ($res['ok'] ?? false) || ! str_contains($siteLog, 'SSHSHIP_SITE=')) {
                preg_match('/SSHSHIP_ERROR=(\w+)/', $siteLog, $m);
                $this->finish($domain, false, $ssl->explain($m[1] ?? null, $siteLog), $siteLog.($res['message'] ?? ''));

                return;
            }
        }

        try {
            $result = $servers->execScript($domain->server, $ssl->scriptForNames($names, $email, $this->forceRenew), 360);
        } catch (\Throwable $e) {
            $this->finish($domain, false, __('Could not reach the server: :error', ['error' => $e->getMessage()]), '');

            return;
        }

        $output = $siteLog.(string) ($result['output'] ?? '').(isset($result['message']) ? "\n".$result['message'] : '');
        $parsed = $ssl->parseResult((bool) ($result['ok'] ?? false), $output);
        if (! $parsed['ok']) {
            $this->finish($domain, false, (string) $parsed['error'], $output);

            return;
        }

        // Re-read the server so the row reflects the certificate NGINX now serves.
        $domain->forceFill(['ssl_status' => null, 'ssl_error' => null, 'ssl_log' => Str::limit($output, 20000, "\n…")])->save();
        $scanner->scan($domain->server);
        $domain->refresh();

        $public = $this->verifyPublic($domain->hostname);
        $domain->forceFill(['verified_public' => $public])->save();

        $message = $domain->httpsActive()
            ? ($public
                ? null
                : __('The certificate is installed, but https://:host is not reachable from the internet. Open port 443 in your firewall / cloud security group.', ['host' => $domain->hostname]))
            : __('certbot finished but NGINX is not serving the new certificate for this hostname yet. Check the NGINX site and reload it.');

        $this->finish($domain, $message === null, $message, $output);
    }

    /** @return list<string> */
    private function names(ServerDomain $domain): array
    {
        $names = [$domain->hostname];
        if ($this->site !== null) {
            if (! empty($this->site['www']) && ! str_starts_with($domain->hostname, 'www.')) {
                $names[] = 'www.'.$domain->hostname;
            }

            return $names;
        }
        // Cover the www / apex twin in the same NGINX site with one certificate.
        $twin = str_starts_with($domain->hostname, 'www.') ? substr($domain->hostname, 4) : 'www.'.$domain->hostname;
        $hasTwin = ServerDomain::query()
            ->where('server_id', $domain->server_id)
            ->where('hostname', $twin)
            ->where('nginx_file', $domain->nginx_file)
            ->exists();
        if ($hasTwin) {
            $names[] = $twin;
        }

        return $names;
    }

    private function verifyPublic(string $host): bool
    {
        try {
            // Any HTTP status is fine: we only care that a trusted TLS handshake succeeded.
            Http::timeout(12)->connectTimeout(8)->withoutRedirecting()->get('https://'.$host.'/');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function finish(ServerDomain $domain, bool $ok, ?string $error, string $output): void
    {
        $domain->forceFill([
            'ssl_status' => $ok ? null : 'failed',
            'ssl_error' => $ok ? null : Str::limit((string) $error, 490),
            'ssl_log' => Str::limit($output, 20000, "\n…") ?: $domain->ssl_log,
        ])->save();

        AuditLog::record($ok ? 'ssl.server_domain_issued' : 'ssl.server_domain_failed', $domain->server, [
            'hostname' => $domain->hostname,
            'error' => $ok ? null : Str::limit((string) $error, 200),
        ]);

        if ($this->actorId) {
            InAppNotification::notify(
                $this->actorId,
                $ok ? 'ssl.issued' : 'ssl.failed',
                $ok ? __('HTTPS is live for :domain', ['domain' => $domain->hostname]) : __('HTTPS setup failed for :domain', ['domain' => $domain->hostname]),
                $ok ? __('Verified from the internet.') : $error,
                route('domains.index', ['server' => $domain->server_id]),
            );
        }
    }
}
