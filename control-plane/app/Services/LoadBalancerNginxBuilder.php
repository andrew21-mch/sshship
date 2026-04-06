<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Server;
use Illuminate\Support\Collection;

/**
 * Builds an NGINX reverse-proxy config for the designated load-balancer server.
 * Backends are all other deploy targets; traffic is proxied to host:backend_port.
 *
 * SSL (Phase 2):
 * - With SSL enabled, an ACME HTTP-01 location is always added (certbot / renewals).
 * - After the control plane has recorded cert metadata (ssl_expires_at or ssl_checked_at),
 *   we emit a full TLS vhost (443 + proxy) and HTTP→HTTPS on :80 so redeploys do not rely on
 *   certbot mutating the file. Until then, only :80 + proxy + ACME; certbot --nginx runs after deploy.
 *
 * Later: per-backend weights/ports, health checks, connectivity checks.
 */
class LoadBalancerNginxBuilder
{
    /**
     * Directory whose filesystem path serves `/.well-known/acme-challenge/` on the balancer only.
     * Not related to project deploy_path (apps run on backends).
     */
    public static function acmeWebroot(): string
    {
        $root = trim((string) config('stackpilot.load_balancer.acme_webroot', '/var/www/stackpilot-acme'));
        if ($root === '' || ! str_starts_with($root, '/')) {
            return '/var/www/stackpilot-acme';
        }
        if (str_contains($root, '..')) {
            return '/var/www/stackpilot-acme';
        }

        return $root;
    }

    public function buildForEntryServer(Project $project, Server $entryServer): string
    {
        $domain = trim((string) ($project->nginx_domain ?? ''));
        if ($domain === '') {
            $domain = '_';
        }

        $port = max(1, min(65535, (int) ($project->load_balance_backend_port ?? 80)));

        $backends = $this->backendServers($project, $entryServer);
        $upstreamName = 'stackpilot_p'.$project->id.'_backends';

        $lines = [
            'upstream '.$upstreamName.' {',
        ];

        if ($project->load_balance_sticky) {
            $lines[] = '    ip_hash;';
        }

        foreach ($backends as $backend) {
            $target = $this->upstreamServerDirective($backend, $port);
            $lines[] = '    server '.$target.' max_fails=3 fail_timeout=30s;';
        }

        $lines[] = '}';
        $lines[] = '';

        if ($this->embedTlsListen443($project, $domain)) {
            $leDir = $this->letsEncryptLiveDir($domain);
            $lines = array_merge($lines, $this->httpRedirectServerBlock($domain));
            $lines = array_merge($lines, $this->httpsProxyServerBlock($domain, $upstreamName, $leDir));
        } elseif ($this->wantsAcmeLocation($project, $domain)) {
            $lines = array_merge($lines, $this->httpProxyServerWithAcme($domain, $upstreamName));
        } else {
            $lines = array_merge($lines, $this->httpProxyServerPlain($domain, $upstreamName));
        }

        return implode("\n", $lines);
    }

    /**
     * @return Collection<int, Server>
     */
    public function backendServers(Project $project, Server $entryServer): Collection
    {
        return $project->deployServers()->filter(fn (Server $s) => $s->id !== $entryServer->id)->values();
    }

    private function wantsAcmeLocation(Project $project, string $domain): bool
    {
        return (bool) $project->ssl_enabled && $domain !== '_';
    }

    /**
     * Emit 443 only when we believe certs already exist on disk (avoids nginx -t failure on first SSL deploy).
     */
    private function embedTlsListen443(Project $project, string $domain): bool
    {
        if (! $this->wantsAcmeLocation($project, $domain)) {
            return false;
        }

        return $project->ssl_expires_at !== null || $project->ssl_checked_at !== null;
    }

    private function letsEncryptLiveDir(string $domain): string
    {
        $host = $domain;
        if (str_contains($domain, ':')) {
            $host = (string) preg_replace('/:\d+$/', '', $domain);
        }
        $safe = preg_replace('/[^a-z0-9.-]+/i', '-', $host) ?? '';

        return $safe !== '' ? strtolower($safe) : 'invalid';
    }

    /** @return list<string> */
    private function acmeChallengeLines(): array
    {
        $webroot = self::acmeWebroot();

        return [
            '    location ^~ /.well-known/acme-challenge/ {',
            '        root '.$webroot.';',
            '        default_type "text/plain";',
            '        try_files $uri =404;',
            '    }',
            '',
        ];
    }

    /** @return list<string> */
    private function proxyLocationLines(string $upstreamName): array
    {
        return [
            '    location / {',
            '        proxy_pass http://'.$upstreamName.';',
            '        proxy_http_version 1.1;',
            '        proxy_connect_timeout 10s;',
            '        proxy_send_timeout 300s;',
            '        proxy_read_timeout 300s;',
            '        proxy_buffering off;',
            '        proxy_set_header Host $host;',
            '        proxy_set_header X-Real-IP $remote_addr;',
            '        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;',
            '        proxy_set_header X-Forwarded-Proto $scheme;',
            '        proxy_set_header Upgrade $http_upgrade;',
            '        proxy_set_header Connection $http_connection;',
            '        proxy_next_upstream error timeout http_502 http_503 http_504;',
            '        proxy_next_upstream_tries 2;',
            '    }',
            '',
        ];
    }

    /** @return list<string> */
    private function httpProxyServerPlain(string $domain, string $upstreamName): array
    {
        $log = $this->safeLogName($domain);

        return array_merge(
            [
                'server {',
                '    listen 80;',
                '    server_name '.$domain.';',
                '',
            ],
            $this->proxyLocationLines($upstreamName),
            [
                '    access_log /var/log/nginx/'.$log.'-lb-access.log;',
                '    error_log /var/log/nginx/'.$log.'-lb-error.log;',
                '}',
            ],
        );
    }

    /** @return list<string> */
    private function httpProxyServerWithAcme(string $domain, string $upstreamName): array
    {
        $log = $this->safeLogName($domain);

        return array_merge(
            [
                'server {',
                '    listen 80;',
                '    server_name '.$domain.';',
                '',
            ],
            $this->acmeChallengeLines(),
            $this->proxyLocationLines($upstreamName),
            [
                '    access_log /var/log/nginx/'.$log.'-lb-access.log;',
                '    error_log /var/log/nginx/'.$log.'-lb-error.log;',
                '}',
            ],
        );
    }

    /** @return list<string> */
    private function httpRedirectServerBlock(string $domain): array
    {
        $log = $this->safeLogName($domain);

        return array_merge(
            [
                'server {',
                '    listen 80;',
                '    server_name '.$domain.';',
                '',
            ],
            $this->acmeChallengeLines(),
            [
                '    location / {',
                '        return 301 https://$host$request_uri;',
                '    }',
                '',
                '    access_log /var/log/nginx/'.$log.'-lb-http-access.log;',
                '    error_log /var/log/nginx/'.$log.'-lb-http-error.log;',
                '}',
                '',
            ],
        );
    }

    /** @return list<string> */
    private function httpsProxyServerBlock(string $domain, string $upstreamName, string $letsEncryptDir): array
    {
        $log = $this->safeLogName($domain);

        return array_merge(
            [
                'server {',
                '    listen 443 ssl http2;',
                '    server_name '.$domain.';',
                '',
                '    ssl_certificate /etc/letsencrypt/live/'.$letsEncryptDir.'/fullchain.pem;',
                '    ssl_certificate_key /etc/letsencrypt/live/'.$letsEncryptDir.'/privkey.pem;',
                '    ssl_session_cache shared:SSL:10m;',
                '    ssl_session_timeout 1d;',
                '    ssl_protocols TLSv1.2 TLSv1.3;',
                '',
            ],
            $this->proxyLocationLines($upstreamName),
            [
                '    access_log /var/log/nginx/'.$log.'-lb-https-access.log;',
                '    error_log /var/log/nginx/'.$log.'-lb-https-error.log;',
                '}',
            ],
        );
    }

    private function upstreamServerDirective(Server $server, int $port): string
    {
        $host = trim($server->host);
        if ($host === '') {
            return '127.0.0.1:'.$port;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return '['.$host.']:'.$port;
        }

        return $host.':'.$port;
    }

    private function safeLogName(string $domain): string
    {
        $s = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $domain) ?? 'lb';

        return trim($s, '._-') ?: 'lb';
    }
}
