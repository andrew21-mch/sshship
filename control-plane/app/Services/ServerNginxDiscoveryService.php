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
}

