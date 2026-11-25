<?php

namespace App\Services\Ssl;

use App\Models\Project;
use App\Models\Server;
use App\Models\ServerCertificate;
use App\Models\ServerDomain;
use App\Rules\DomainNames;
use App\Services\ServerService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Reads what is really on a server: every NGINX hostname and the certificate NGINX serves for it
 * (probed over TLS with SNI from the server itself, so no root is needed), plus certbot's own list
 * when sudo is available. Results are stored in server_domains and synced onto matching projects.
 */
class ServerTlsScanner
{
    private const MAX_HOSTS = 80;

    public function __construct(private readonly ServerService $servers) {}

    /**
     * @return array{ok: bool, message?: string, count?: int}
     */
    public function scan(Server $server): array
    {
        try {
            $result = $this->servers->execScript($server, self::script($server->sudo_password), 150);
        } catch (\Throwable $e) {
            return $this->fail($server, $e->getMessage());
        }
        $out = (string) ($result['output'] ?? '');
        if (! ($result['ok'] ?? false) || ! str_contains($out, '__SSHSHIP_TLS_SCAN__')) {
            return $this->fail($server, (string) ($result['message'] ?? __('Could not read NGINX on this server.')));
        }

        $parsed = self::parse($out);
        $now = now();
        $seen = [];

        foreach ($parsed['hosts'] as $host => $info) {
            $cert = $parsed['certs'][$host] ?? null;
            $certbot = self::certbotFor($host, $parsed['certbot']);
            $expires = $cert['expires'] ?? $certbot['expires'] ?? null;

            $row = ServerDomain::query()->firstOrNew(['server_id' => $server->id, 'hostname' => $host]);
            $row->fill([
                'nginx_file' => $info['file'],
                'listens_https' => $info['listens_https'],
                'has_certificate' => $cert !== null,
                'certificate_matches' => $cert !== null && self::sanCovers($cert['names'], $host),
                'certificate_expires_at' => $expires,
                'certificate_issuer' => $cert['issuer'] ?? null,
                'certificate_path' => $info['cert_path'] ?: ($certbot ? '/etc/letsencrypt/live/'.$certbot['name'].'/fullchain.pem' : null),
                'managed_by_certbot' => $certbot !== null || str_contains((string) $info['cert_path'], '/etc/letsencrypt/'),
                'scanned_at' => $now,
            ]);
            // A finished scan supersedes a stale failure once HTTPS works.
            if ($row->ssl_status === 'failed' && $row->httpsActive()) {
                $row->ssl_status = null;
                $row->ssl_error = null;
            }
            $row->save();
            $seen[] = $row->id;
        }

        // Hostnames removed from NGINX disappear (unless an HTTPS job is running on them).
        ServerDomain::query()
            ->where('server_id', $server->id)
            ->whereNotIn('id', $seen ?: [0])
            ->where(fn ($q) => $q->whereNull('ssl_status')->orWhere('ssl_status', '!=', 'issuing'))
            ->delete();

        $warning = null;
        if ($parsed['unreadable'] !== []) {
            $warning = __(':count NGINX file(s) could not be read by :user (:files). :reason', [
                'count' => count($parsed['unreadable']),
                'user' => $server->ssh_user,
                'files' => implode(', ', array_slice($parsed['unreadable'], 0, 3)).(count($parsed['unreadable']) > 3 ? '…' : ''),
                'reason' => app(SslSetupService::class)->explain($parsed['sudo_error'] ?? 'sudo_password_needed', ''),
            ]);
        }
        $this->syncCertificates($server, $parsed, $now);
        $server->forceFill(['domains_scanned_at' => $now, 'domains_scan_error' => $warning ? mb_substr($warning, 0, 490) : null])->save();
        $this->syncProjects($server);

        return ['ok' => true, 'count' => count($seen)];
    }

    /**
     * Store certbot's certificates and whether any NGINX site references them.
     * Only when certbot's list was readable — otherwise keep what we knew.
     */
    private function syncCertificates(Server $server, array $parsed, Carbon $now): void
    {
        $server->forceFill(['certificates_listed' => $parsed['certbot_listed']])->save();
        if (! $parsed['certbot_listed']) {
            return;
        }

        $seen = [];
        foreach ($parsed['certbot'] as $c) {
            if (! ServerCertificate::validName($c['name'])) {
                continue;
            }
            $usedBy = collect($parsed['crt_refs'])
                ->filter(fn ($r) => str_contains($r['path'], '/live/'.$c['name'].'/'))
                ->pluck('file')->unique()->values()->all();

            $row = ServerCertificate::query()->updateOrCreate(
                ['server_id' => $server->id, 'name' => $c['name']],
                ['domains' => $c['domains'], 'expires_at' => $c['expires'], 'in_use' => $usedBy !== [], 'used_by' => $usedBy, 'scanned_at' => $now],
            );
            $seen[] = $row->id;
        }
        ServerCertificate::query()->where('server_id', $server->id)->whereNotIn('id', $seen ?: [0])->delete();
    }

    /** Link rows to projects by hostname and copy real HTTPS state onto those projects. */
    public function syncProjects(Server $server): void
    {
        $domains = ServerDomain::query()->where('server_id', $server->id)->get()->keyBy('hostname');

        foreach (Project::query()->where('server_id', $server->id)->whereNotNull('nginx_domain')->get() as $project) {
            $rows = collect(DomainNames::split((string) $project->nginx_domain))
                ->map(fn ($h) => $domains->get($h))
                ->filter();
            if ($rows->isEmpty()) {
                continue;
            }
            foreach ($rows as $d) {
                if ($d->project_id !== $project->id) {
                    $d->forceFill(['project_id' => $project->id])->save();
                }
            }

            $active = $rows->filter(fn (ServerDomain $d) => $d->httpsActive());
            if ($active->isNotEmpty()) {
                $project->forceFill([
                    'ssl_enabled' => true,
                    'ssl_expires_at' => $active->min('certificate_expires_at'),
                    'ssl_checked_at' => now(),
                    'ssl_setup_status' => $project->ssl_setup_status === 'issuing' ? 'issuing' : 'active',
                    'ssl_setup_error' => null,
                ])->save();
            }
        }
    }

    /**
     * @return array{hosts: array<string, array{file: string, listens_https: bool, cert_path: string}>, certs: array<string, array{expires: ?Carbon, issuer: string, names: list<string>}>, certbot: list<array{name: string, domains: list<string>, expires: ?Carbon}>}
     */
    public static function parse(string $out): array
    {
        $hosts = [];
        $certs = [];
        $certbot = [];
        $unreadable = [];
        $crtRefs = [];
        $certbotListed = false;
        preg_match('/SSHSHIP_ERROR=(\w+)/', $out, $sudoErr);

        foreach (preg_split('/\R/', $out) ?: [] as $line) {
            $f = explode("\t", $line);
            switch ($f[0]) {
                case 'SITE':
                    [, $file, $names, $l443, $crt] = array_pad($f, 5, '');
                    foreach (array_filter(explode(',', strtolower($names))) as $h) {
                        if (! self::isScannableHost($h)) {
                            continue;
                        }
                        // Prefer the file that serves HTTPS when a hostname appears in several.
                        if (! isset($hosts[$h]) || ($l443 === '1' && ! $hosts[$h]['listens_https'])) {
                            $hosts[$h] = ['file' => $file, 'listens_https' => $l443 === '1', 'cert_path' => trim($crt)];
                        }
                    }
                    break;
                case 'CERT':
                    [, $h, $end, $issuer, $san] = array_pad($f, 5, '');
                    $certs[strtolower($h)] = [
                        'expires' => self::date($end),
                        'issuer' => self::issuerName($issuer),
                        'names' => array_values(array_filter(array_map('strtolower', array_map('trim', explode(',', $san))))),
                    ];
                    break;
                case 'CRT':
                    $crtRefs[] = ['file' => trim($f[1] ?? ''), 'path' => trim($f[2] ?? '')];
                    break;
                case 'CBLIST':
                    $certbotListed = true;
                    break;
                case 'UNREADABLE':
                    $unreadable[] = trim($f[1] ?? '');
                    break;
                case 'CB':
                    [, $name, $domains, $exp] = array_pad($f, 4, '');
                    $certbot[] = [
                        'name' => trim($name),
                        'domains' => array_values(array_filter(preg_split('/\s+/', strtolower(trim($domains))) ?: [])),
                        'expires' => self::date(substr(trim($exp), 0, 25)),
                    ];
                    break;
            }
        }

        return [
            'hosts' => array_slice($hosts, 0, self::MAX_HOSTS, true),
            'certs' => $certs,
            'certbot' => $certbot,
            'unreadable' => array_values(array_filter($unreadable)),
            'crt_refs' => $crtRefs,
            'certbot_listed' => $certbotListed,
            'sudo_error' => $sudoErr[1] ?? null,
        ];
    }

    /** @param  list<string>  $names */
    public static function sanCovers(array $names, string $host): bool
    {
        foreach ($names as $n) {
            if ($n === $host) {
                return true;
            }
            if (str_starts_with($n, '*.') && substr_count($host, '.') === substr_count($n, '.')
                && str_ends_with($host, substr($n, 1))) {
                return true;
            }
        }

        return false;
    }

    private static function isScannableHost(string $h): bool
    {
        return $h !== '' && $h !== '_' && $h !== 'localhost'
            && ! str_contains($h, '*') && ! str_starts_with($h, '~')
            && ! filter_var($h, FILTER_VALIDATE_IP)
            && (bool) preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/', $h);
    }

    /** @param  list<array{name: string, domains: list<string>, expires: ?Carbon}>  $certbot */
    private static function certbotFor(string $host, array $certbot): ?array
    {
        foreach ($certbot as $c) {
            if (self::sanCovers($c['domains'], $host)) {
                return $c;
            }
        }

        return null;
    }

    private static function date(string $s): ?Carbon
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        try {
            return Carbon::parse($s);
        } catch (\Throwable) {
            return null;
        }
    }

    /** "C = US, O = Let's Encrypt, CN = R11" → "Let's Encrypt (R11)" */
    private static function issuerName(string $issuer): string
    {
        preg_match('/O\s*=\s*([^,\/]+)/', $issuer, $o);
        preg_match('/CN\s*=\s*([^,\/]+)/', $issuer, $cn);
        $name = trim($o[1] ?? '') ?: trim($cn[1] ?? '') ?: trim($issuer);

        return mb_substr($name.(isset($o[1], $cn[1]) ? ' ('.trim($cn[1]).')' : ''), 0, 250);
    }

    private function fail(Server $server, string $message): array
    {
        Log::info('TLS scan failed', ['server_id' => $server->id, 'error' => $message]);
        $server->forceFill(['domains_scan_error' => mb_substr($message, 0, 490)])->save();

        return ['ok' => false, 'message' => $message];
    }

    /** Read-only. Nothing from the control plane is interpolated into it. */
    public static function script(?string $sudoPassword = null): string
    {
        // Root is optional for a scan: without it we still probe certificates, but report unreadable files.
        return SudoShell::header($sudoPassword, false)."\n".<<<'BASH'
echo "__SSHSHIP_TLS_SCAN__"

files=""
for d in /etc/nginx/sites-enabled /etc/nginx/conf.d; do
  [ -d "$d" ] || continue
  for f in "$d"/*; do
    [ -f "$f" ] && files="$files$f
"
  done
done

hosts=""
while IFS= read -r f; do
  [ -z "$f" ] && continue
  # Both reads failing means the file is root-only and we have no sudo: say so instead of skipping silently.
  content="$($SUDO cat "$f" 2>/dev/null || cat "$f" 2>/dev/null)" || { printf 'UNREADABLE\t%s\n' "$f"; continue; }
  sn="$(printf '%s\n' "$content" | grep -E '^[[:space:]]*server_name[[:space:]]' | sed -E 's/^[[:space:]]*server_name[[:space:]]+//; s/;.*$//' | tr -s ' \t' '\n\n' | sed '/^$/d' | sort -u | tr '\n' ',' | sed 's/,$//')"
  l443=0
  printf '%s\n' "$content" | grep -Eq '^[[:space:]]*listen[[:space:]][^;]*443' && l443=1
  crt="$(printf '%s\n' "$content" | grep -E '^[[:space:]]*ssl_certificate[[:space:]]' | head -n1 | sed -E 's/^[[:space:]]*ssl_certificate[[:space:]]+//; s/;.*$//')"
  printf 'SITE\t%s\t%s\t%s\t%s\n' "$f" "$sn" "$l443" "$crt"
  printf '%s\n' "$content" | grep -E '^[[:space:]]*ssl_certificate[[:space:]]' | sed -E 's/^[[:space:]]*ssl_certificate[[:space:]]+//; s/;.*$//' | while IFS= read -r c; do
    printf 'CRT\t%s\t%s\n' "$f" "$c"
  done
  hosts="$hosts,$sn"
done <<EOF
$files
EOF

probe() {
  echo | timeout 4 openssl s_client -connect "$1" -servername "$2" 2>/dev/null | sed -n '/BEGIN CERTIFICATE/,/END CERTIFICATE/p'
}

printf '%s' "$hosts" | tr ',' '\n' | sort -u | head -n 80 | while IFS= read -r h; do
  case "$h" in ""|_|localhost|*'*'*|'~'*) continue;; esac
  printf '%s' "$h" | grep -Eq '^[A-Za-z0-9.-]+$' || continue
  printf '%s' "$h" | grep -Eq '^[0-9.]+$' && continue
  pem="$(probe 127.0.0.1:443 "$h")"
  [ -z "$pem" ] && pem="$(probe "$h:443" "$h")"
  if [ -n "$pem" ]; then
    end="$(printf '%s\n' "$pem" | openssl x509 -noout -enddate 2>/dev/null | sed 's/notAfter=//')"
    iss="$(printf '%s\n' "$pem" | openssl x509 -noout -issuer 2>/dev/null | sed -E 's/^issuer= *//')"
    san="$(printf '%s\n' "$pem" | openssl x509 -noout -text 2>/dev/null | grep -o 'DNS:[^,[:space:]]*' | sed 's/DNS://' | tr '\n' ',' | sed 's/,$//')"
    if [ -z "$san" ]; then
      san="$(printf '%s\n' "$pem" | openssl x509 -noout -subject 2>/dev/null | grep -o 'CN *= *[^,/]*' | sed -E 's/CN *= *//')"
    fi
    printf 'CERT\t%s\t%s\t%s\t%s\n' "$h" "$end" "$iss" "$san"
  fi
done

if command -v certbot >/dev/null 2>&1 && { [ "$(id -u)" = "0" ] || [ -n "$SUDO" ]; }; then
  echo "CBLIST"
  $SUDO certbot certificates 2>/dev/null | awk '
    /Certificate Name:/ { n=$3 }
    /Domains:/ { sub(/.*Domains: */, ""); d=$0 }
    /Expiry Date:/ { sub(/.*Expiry Date: */, ""); printf "CB\t%s\t%s\t%s\n", n, d, $0 }'
fi
exit 0
BASH;
    }
}
