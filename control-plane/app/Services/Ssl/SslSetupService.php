<?php

namespace App\Services\Ssl;

use App\Models\Project;
use App\Rules\DomainNames;

/**
 * Guided Let's Encrypt setup for a project: DNS pre-check, a safe certbot script, and
 * plain-language explanations of the usual failures.
 */
class SslSetupService
{
    public function __construct(private readonly DnsResolver $dns) {}

    /**
     * Hostnames a certificate will cover (no IPs, no wildcards — HTTP validation can't do those).
     *
     * @return list<string>
     */
    public function certificateNames(Project $project): array
    {
        $names = array_values(array_filter(
            DomainNames::split((string) $project->nginx_domain),
            fn ($n) => ! filter_var($n, FILTER_VALIDATE_IP) && ! str_starts_with($n, '*.'),
        ));
        if ($project->ssl_include_www && $names !== []) {
            $primary = $names[0];
            if (! str_starts_with($primary, 'www.') && substr_count($primary, '.') === 1) {
                $names[] = 'www.'.$primary;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Does each name resolve to the project's server?
     *
     * @return array{ok: bool, server_ips: list<string>, names: list<array{name: string, ips: list<string>, ok: bool}>}
     */
    public function dnsCheck(Project $project): array
    {
        $serverIps = $project->server ? $this->dns->ips((string) $project->server->host) : [];
        $rows = [];
        foreach ($this->certificateNames($project) as $name) {
            $ips = $this->dns->ips($name);
            $rows[] = [
                'name' => $name,
                'ips' => $ips,
                'ok' => $ips !== [] && array_intersect($ips, $serverIps) !== [],
            ];
        }

        return [
            'ok' => $rows !== [] && collect($rows)->every(fn ($r) => $r['ok']),
            'server_ips' => $serverIps,
            'names' => $rows,
        ];
    }

    /** Bash run on the server. Every interpolated value is shell-quoted. */
    public function issueScript(Project $project, bool $forceRenew = false): string
    {
        return $this->scriptForNames($this->certificateNames($project), $project->ssl_email, $forceRenew);
    }

    /**
     * certbot --nginx for any hostnames that already have an NGINX server block (project or not).
     *
     * @param  list<string>  $names  validated hostnames; the first one names the certificate
     */
    public function scriptForNames(array $names, ?string $email, bool $forceRenew = false): string
    {
        $d = implode(' ', array_map(fn ($n) => '-d '.escapeshellarg($n), $names));
        $account = filled($email)
            ? '-m '.escapeshellarg((string) $email)
            : '--register-unsafely-without-email';
        $renew = $forceRenew ? '--force-renewal' : '--keep-until-expiring';
        $primary = escapeshellarg($names[0] ?? '');
        $firstName = escapeshellarg($names[0] ?? '');

        return <<<BASH
set -uo pipefail
SUDO=""
if [ "\$(id -u)" != "0" ]; then
  if sudo -n true 2>/dev/null; then SUDO="sudo -n"; else
    echo "SSHSHIP_ERROR=needs_root"; exit 1
  fi
fi

if ! command -v nginx >/dev/null 2>&1; then echo "SSHSHIP_ERROR=no_nginx"; exit 1; fi

if ! command -v certbot >/dev/null 2>&1 || ! \$SUDO certbot plugins 2>/dev/null | grep -q nginx; then
  echo "==> Installing certbot"
  if command -v apt-get >/dev/null 2>&1; then
    \$SUDO env DEBIAN_FRONTEND=noninteractive apt-get update -qq && \
    \$SUDO env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq certbot python3-certbot-nginx
  elif command -v dnf >/dev/null 2>&1; then
    \$SUDO dnf install -y -q certbot python3-certbot-nginx
  elif command -v yum >/dev/null 2>&1; then
    \$SUDO yum install -y -q certbot python3-certbot-nginx
  fi
  command -v certbot >/dev/null 2>&1 || { echo "SSHSHIP_ERROR=certbot_install_failed"; exit 1; }
fi

if ! \$SUDO nginx -T 2>/dev/null | grep -Eq "server_name[^;]*[[:space:]]{$this->grepWord($names[0] ?? '')}([[:space:];]|\$)"; then
  echo "SSHSHIP_ERROR=no_server_block"; exit 1
fi

echo "==> Requesting certificate for {$this->display($names)}"
\$SUDO certbot --nginx {$d} --non-interactive --agree-tos {$account} --redirect {$renew} 2>&1
rc=\$?
if [ \$rc -ne 0 ]; then echo "SSHSHIP_ERROR=certbot_failed"; exit \$rc; fi

# Make sure automatic renewal is scheduled (systemd timer, snap timer, or a cron fallback).
if \$SUDO systemctl list-unit-files 2>/dev/null | grep -q '^certbot.timer'; then
  \$SUDO systemctl enable --now certbot.timer >/dev/null 2>&1 && echo "SSHSHIP_RENEWAL=systemd"
elif \$SUDO systemctl list-unit-files 2>/dev/null | grep -q '^snap.certbot.renew.timer'; then
  echo "SSHSHIP_RENEWAL=snap"
else
  ( \$SUDO crontab -l 2>/dev/null | grep -v 'certbot renew'; echo "17 3 * * * certbot renew --quiet --deploy-hook 'systemctl reload nginx'" ) | \$SUDO crontab - && echo "SSHSHIP_RENEWAL=cron"
fi

\$SUDO nginx -t >/dev/null 2>&1 && \$SUDO systemctl reload nginx >/dev/null 2>&1 || true

CERT="/etc/letsencrypt/live/"{$primary}"/fullchain.pem"
if \$SUDO test -f "\$CERT"; then
  echo "SSHSHIP_EXPIRES=\$(\$SUDO openssl x509 -noout -enddate -in "\$CERT" | sed 's/notAfter=//')"
fi
echo "SSHSHIP_OK=1 name="{$firstName}
BASH;
    }

    /**
     * @return array{ok: bool, expires_at: ?string, renewal: ?string, error: ?string}
     */
    public function parseResult(bool $execOk, string $output): array
    {
        preg_match('/SSHSHIP_EXPIRES=(.+)/', $output, $exp);
        preg_match('/SSHSHIP_RENEWAL=(\w+)/', $output, $ren);
        preg_match('/SSHSHIP_ERROR=(\w+)/', $output, $err);
        $ok = $execOk && str_contains($output, 'SSHSHIP_OK=1') && empty($err);

        return [
            'ok' => $ok,
            'expires_at' => isset($exp[1]) ? trim($exp[1]) : null,
            'renewal' => $ren[1] ?? null,
            'error' => $ok ? null : $this->explain($err[1] ?? null, $output),
        ];
    }

    /** Turn certbot/OS output into something a person can act on. */
    public function explain(?string $code, string $output): string
    {
        $o = strtolower($output);

        return match (true) {
            $code === 'needs_root' => __('The SSH user needs root or passwordless sudo to install certificates.'),
            $code === 'no_nginx' => __('NGINX is not installed on this server. Turn on NGINX for this project and deploy once.'),
            $code === 'certbot_install_failed' => __('Could not install certbot automatically. Install it on the server (apt install certbot python3-certbot-nginx) and try again.'),
            $code === 'nginx_invalid' => __('NGINX rejected the new site configuration, so nothing was changed. See the log below.'),
            $code === 'no_server_block' => __('NGINX has no site for this domain yet. Turn on NGINX for this project, deploy once, then set up SSL.'),
            str_contains($o, 'nxdomain') || str_contains($o, 'dns problem') => __('The domain does not resolve. Create an A record pointing to your server and wait a few minutes for DNS to update.'),
            str_contains($o, 'timeout during connect') || str_contains($o, 'firewall') || str_contains($o, 'connection refused') => __('Let’s Encrypt could not reach your server on port 80. Open ports 80 and 443 in the server firewall and your cloud provider’s security group.'),
            str_contains($o, 'unauthorized') && str_contains($o, 'invalid response') => __('The domain points somewhere else (or through a proxy). Make sure the A record points to this server; if you use Cloudflare, set it to “DNS only” while issuing.'),
            str_contains($o, 'too many certificates') || str_contains($o, 'rate limit') => __('Let’s Encrypt rate limit reached for this domain. Wait before retrying (usually up to a week for duplicate certificates).'),
            str_contains($o, 'caa record') => __('A CAA DNS record on this domain does not allow Let’s Encrypt. Add letsencrypt.org to your CAA records.'),
            default => __('Certificate setup failed. See the log below for details.'),
        };
    }

    /** @param  list<string>  $names */
    private function display(array $names): string
    {
        // Already validated hostnames; strip anything unexpected anyway since this lands in an echo.
        return preg_replace('/[^a-z0-9.\- ]/', '', implode(' ', $names)) ?? '';
    }

    private function grepWord(string $name): string
    {
        return preg_quote(preg_replace('/[^a-z0-9.\-]/', '', $name) ?? '', '/');
    }
}
