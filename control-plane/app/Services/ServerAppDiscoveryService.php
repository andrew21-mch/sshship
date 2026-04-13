<?php

namespace App\Services;

use App\Models\Server;

class ServerAppDiscoveryService
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /**
     * Discover likely app roots on a server (best-effort).
     *
     * @return array{ok: bool, apps?: list<array{path: string, markers: list<string>}>, message?: string, output?: string}
     */
    public function discover(Server $server, int $timeoutSeconds = 60): array
    {
        // Common locations across Ubuntu/Debian + typical panel layouts.
        $roots = [
            '/var/www',
            '/webapps',
            '/webapps/deploys',
            '/opt/deploys',
            '/opt',
            '/home',
        ];

        $rootsLines = implode("\n", $roots);
        $rootsB64 = base64_encode($rootsLines);

        $script = <<<BASH
set -euo pipefail
ROOTS_B64='{$rootsB64}'
ROOTS="\$(printf '%s' "\$ROOTS_B64" | base64 -d | tr -d '\r')"

is_app_dir() {
  local d="\$1"
  local m=""
  [[ -d "\$d/.git" ]] && m="\$m git"
  [[ -f "\$d/composer.json" ]] && m="\$m composer"
  [[ -f "\$d/package.json" ]] && m="\$m node"
  [[ -f "\$d/docker-compose.yml" || -f "\$d/docker-compose.yaml" ]] && m="\$m docker"
  [[ -f "\$d/artisan" ]] && m="\$m laravel"
  [[ -f "\$d/public/index.php" ]] && m="\$m php"
  [[ -n "\${m// }" ]]
}

echo "__APPS__"
while IFS= read -r root || [[ -n "\$root" ]]; do
  root="\${root%\r}"
  [[ -z "\$root" ]] && continue
  [[ -d "\$root" ]] || continue
  # Search only 3 levels deep for speed.
  find "\$root" -mindepth 1 -maxdepth 3 -type d 2>/dev/null | while IFS= read -r d; do
    if is_app_dir "\$d"; then
      m=""
      [[ -d "\$d/.git" ]] && m="\$m,git"
      [[ -f "\$d/composer.json" ]] && m="\$m,composer"
      [[ -f "\$d/package.json" ]] && m="\$m,node"
      [[ -f "\$d/docker-compose.yml" || -f "\$d/docker-compose.yaml" ]] && m="\$m,docker"
      [[ -f "\$d/artisan" ]] && m="\$m,laravel"
      [[ -f "\$d/public/index.php" ]] && m="\$m,php"
      m="\${m#,}"
      printf '%s\t%s\n' "\$d" "\$m"
    fi
  done
done <<< "\$ROOTS"
BASH;

        $result = $this->servers->execScript($server, $script, $timeoutSeconds);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $result['message'] ?? 'Remote discovery failed.',
                'output' => (string) ($result['output'] ?? ''),
            ];
        }

        $out = (string) ($result['output'] ?? '');
        if (! str_contains($out, '__APPS__')) {
            return ['ok' => false, 'message' => 'Unexpected remote output.', 'output' => $out];
        }

        $lines = preg_split('/\R/u', $out) ?: [];
        $apps = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || $line === '__APPS__') {
                continue;
            }
            $parts = explode("\t", $line, 2);
            $path = trim((string) ($parts[0] ?? ''));
            $markersRaw = trim((string) ($parts[1] ?? ''));
            if ($path === '' || ! str_starts_with($path, '/')) {
                continue;
            }
            $markers = $markersRaw !== '' ? array_values(array_filter(array_map('trim', explode(',', $markersRaw)))) : [];
            $apps[] = [
                'path' => $path,
                'markers' => $markers,
            ];
        }

        // De-dupe by path.
        $byPath = [];
        foreach ($apps as $a) {
            $byPath[$a['path']] = $a;
        }

        return [
            'ok' => true,
            'apps' => array_values($byPath),
        ];
    }
}

