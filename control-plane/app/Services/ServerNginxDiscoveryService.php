<?php

namespace App\Services;

use App\Models\Server;

class ServerNginxDiscoveryService
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /**
     * Best-effort discovery of NGINX vhosts.
     *
     * @return array{ok: bool, sites?: list<array{file: string, server_names: list<string>, roots: list<string>}>, message?: string, output?: string}
     */
    public function discoverSites(Server $server, int $timeoutSeconds = 30): array
    {
        $script = <<<'BASH'
set -euo pipefail

echo "__NGINX_SITES__"

paths=""
for d in /etc/nginx/sites-enabled /etc/nginx/conf.d; do
  if [ -d "$d" ]; then
    for f in "$d"/*; do
      [ -e "$f" ] || continue
      paths="$paths
$f"
    done
  fi
done

echo "$paths" | while IFS= read -r f; do
  f="${f%$'\r'}"
  [ -z "$f" ] && continue
  [ -f "$f" ] || continue

  # Extract server_name + root (very forgiving; may include commented lines in unusual configs).
  sn="$(grep -E '^[[:space:]]*server_name[[:space:]]+' "$f" 2>/dev/null | head -n 20 | sed -E 's/^[[:space:]]*server_name[[:space:]]+//; s/;.*$//')"
  rt="$(grep -E '^[[:space:]]*root[[:space:]]+' "$f" 2>/dev/null | head -n 20 | sed -E 's/^[[:space:]]*root[[:space:]]+//; s/;.*$//')"

  # flatten whitespace -> commas
  sn="$(printf '%s\n' "$sn" | tr '\t' ' ' | tr -s ' ' | tr ' ' ',' | sed 's/,$//')"
  rt="$(printf '%s\n' "$rt" | tr '\t' ' ' | tr -s ' ' | tr ' ' ',' | sed 's/,$//')"

  if [ -n "${sn// }" ] || [ -n "${rt// }" ]; then
    printf '%s\t%s\t%s\n' "$f" "$sn" "$rt"
  fi
done
BASH;

        $result = $this->servers->execScript($server, $script, $timeoutSeconds);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $result['message'] ?? 'NGINX discovery failed.',
                'output' => (string) ($result['output'] ?? ''),
            ];
        }

        $out = (string) ($result['output'] ?? '');
        if (! str_contains($out, '__NGINX_SITES__')) {
            return ['ok' => false, 'message' => 'Unexpected remote output.', 'output' => $out];
        }

        $lines = preg_split('/\R/u', $out) ?: [];
        $sites = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || $line === '__NGINX_SITES__') {
                continue;
            }
            [$file, $sn, $rt] = array_pad(explode("\t", $line, 3), 3, '');
            $file = trim($file);
            if ($file === '' || ! str_starts_with($file, '/')) {
                continue;
            }
            $serverNames = array_values(array_filter(array_map('trim', explode(',', (string) $sn))));
            $roots = array_values(array_filter(array_map('trim', explode(',', (string) $rt))));
            $sites[] = [
                'file' => $file,
                'server_names' => $serverNames,
                'roots' => $roots,
            ];
        }

        return ['ok' => true, 'sites' => $sites];
    }

    /**
     * Fetch the effective NGINX vhost config for a domain from the server.
     * Prefers sites-enabled (live) and resolves symlinks.
     *
     * @return array{ok: bool, file?: string, content?: string, message?: string, output?: string}
     */
    public function fetchSiteConfig(Server $server, string $domain, int $timeoutSeconds = 30): array
    {
        $domain = trim($domain);
        if ($domain === '') {
            return ['ok' => false, 'message' => 'Domain is empty.'];
        }

        $b64 = base64_encode($domain);
        $script = str_replace('__DOMAIN_B64__', $b64, <<<'BASH'
set -euo pipefail
DOMAIN="$(echo '__DOMAIN_B64__' | base64 -d | tr -d '\r' | tr '[:upper:]' '[:lower:]')"

echo "__NGINX_SITE_CONFIG__"

find_match() {
  local d="$1"
  [ -d "$d" ] || return 1
  for f in "$d"/*; do
    [ -e "$f" ] || continue
    [ -f "$f" ] || continue
    # quick match: server_name line contains the domain token (space or semicolon separated)
    if grep -E "^[[:space:]]*server_name[[:space:]]+.*(^|[[:space:]])${DOMAIN}([[:space:]]|;)" "$f" >/dev/null 2>&1; then
      echo "$f"
      return 0
    fi
  done
  return 1
}

match=""
match="$(find_match /etc/nginx/sites-enabled || true)"
if [ -z "$match" ]; then
  match="$(find_match /etc/nginx/sites-available || true)"
fi

if [ -z "$match" ]; then
  echo "ERROR\tNo vhost found for ${DOMAIN}"
  exit 0
fi

real="$match"
if command -v readlink >/dev/null 2>&1; then
  real="$(readlink -f "$match" 2>/dev/null || echo "$match")"
fi

if [ ! -f "$real" ]; then
  echo "ERROR\tMatched file missing: $real"
  exit 0
fi

echo "OK\t$real"
base64 < "$real" | tr -d '\n'
echo ""
BASH);

        $result = $this->servers->execScript($server, $script, $timeoutSeconds);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $result['message'] ?? 'NGINX read failed.',
                'output' => (string) ($result['output'] ?? ''),
            ];
        }

        $out = (string) ($result['output'] ?? '');
        if (! str_contains($out, '__NGINX_SITE_CONFIG__')) {
            return ['ok' => false, 'message' => 'Unexpected remote output.', 'output' => $out];
        }

        $lines = preg_split('/\R/u', $out) ?: [];
        $mode = null;
        $file = null;
        $b64Content = null;
        foreach ($lines as $line) {
            $line = (string) $line;
            if (trim($line) === '__NGINX_SITE_CONFIG__') {
                $mode = 'meta';
                continue;
            }
            if ($mode === null) {
                continue;
            }
            if ($mode === 'meta') {
                $parts = explode("\t", trim($line), 3);
                if (($parts[0] ?? '') !== 'OK') {
                    return ['ok' => false, 'message' => $parts[1] ?? 'No vhost found.', 'output' => $out];
                }
                $file = $parts[1] ?? null;
                $mode = 'content';
                continue;
            }
            if ($mode === 'content') {
                $b64Content = trim($line);
                break;
            }
        }

        if (! is_string($file) || $file === '' || ! is_string($b64Content) || $b64Content === '') {
            return ['ok' => false, 'message' => 'Could not parse remote vhost content.', 'output' => $out];
        }

        $decoded = base64_decode($b64Content, true);
        if (! is_string($decoded)) {
            return ['ok' => false, 'message' => 'Could not decode remote vhost content.', 'output' => $out];
        }

        return ['ok' => true, 'file' => $file, 'content' => $decoded];
    }
}

