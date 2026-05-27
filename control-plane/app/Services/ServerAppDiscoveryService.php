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
  [[ -f "\$d/docker-compose.yml" || -f "\$d/docker-compose.yaml" || -f "\$d/compose.yml" || -f "\$d/compose.yaml" ]] && m="\$m docker"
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
      [[ -f "\$d/docker-compose.yml" || -f "\$d/docker-compose.yaml" || -f "\$d/compose.yml" || -f "\$d/compose.yaml" ]] && m="\$m,docker"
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

    /**
     * Inspect a specific app directory for metadata (.env + git remote).
     *
     * @return array{ok: bool, path?: string, env_b64?: string|null, git_remote?: string|null, markers?: list<string>, compose_file?: string|null, message?: string, output?: string}
     */
    public function inspect(Server $server, string $absolutePath, int $timeoutSeconds = 30): array
    {
        $path = trim((string) str_replace("\r", '', $absolutePath));
        if ($path === '' || ! str_starts_with($path, '/')) {
            return ['ok' => false, 'message' => 'Path must be absolute.'];
        }
        $pathB64 = base64_encode($path);

        $script = <<<BASH
set -euo pipefail
P_B64='{$pathB64}'
P="\$(printf '%s' "\$P_B64" | base64 -d | tr -d '\r')"
[[ -d "\$P" ]] || { echo "__ERR__not_a_directory"; exit 0; }

markers=""
[[ -d "\$P/.git" ]] && markers="\$markers,git"
[[ -f "\$P/composer.json" ]] && markers="\$markers,composer"
[[ -f "\$P/package.json" ]] && markers="\$markers,node"
[[ -f "\$P/docker-compose.yml" || -f "\$P/docker-compose.yaml" || -f "\$P/compose.yml" || -f "\$P/compose.yaml" ]] && markers="\$markers,docker"
[[ -f "\$P/artisan" ]] && markers="\$markers,laravel"
[[ -f "\$P/public/index.php" ]] && markers="\$markers,php"
markers="\${markers#,}"

compose_file=""
for candidate in "\$P/docker-compose.yml" "\$P/docker-compose.yaml" "\$P/compose.yml" "\$P/compose.yaml"; do
  if [ -f "\$candidate" ]; then
    compose_file="\$candidate"
    break
  fi
done

echo "__INSPECT__"
printf '%s\n' "\$P"
printf '%s\n' "\$markers"

# git remote
if command -v git >/dev/null 2>&1 && [ -d "\$P/.git" ]; then
  (git -C "\$P" remote get-url origin 2>/dev/null || true) | head -n 1
else
  echo ""
fi

printf '%s\n' "\$compose_file"

# .env (base64)
if [ -f "\$P/.env" ]; then
  echo "__ENV_B64__"
  head -c 65535 "\$P/.env" 2>/dev/null | base64 -w0 2>/dev/null || head -c 65535 "\$P/.env" | base64 | tr -d '\n'
else
  echo "__ENV_B64__"
  echo ""
fi
BASH;

        $result = $this->servers->execScript($server, $script, $timeoutSeconds);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => $result['message'] ?? 'Remote inspect failed.',
                'output' => (string) ($result['output'] ?? ''),
            ];
        }

        $out = (string) ($result['output'] ?? '');
        if (str_contains($out, '__ERR__')) {
            return ['ok' => false, 'message' => 'Path not accessible on server.', 'output' => $out];
        }
        if (! str_contains($out, '__INSPECT__') || ! str_contains($out, '__ENV_B64__')) {
            return ['ok' => false, 'message' => 'Unexpected remote output.', 'output' => $out];
        }

        [, $after] = explode('__INSPECT__', $out, 2);
        [$head, $envPart] = explode('__ENV_B64__', $after, 2);
        $lines = preg_split('/\R/u', trim($head)) ?: [];
        $pathOut = $lines[0] ?? '';
        $markersRaw = $lines[1] ?? '';
        $remote = $lines[2] ?? '';
        $composeFile = $lines[3] ?? '';

        $markers = $markersRaw !== '' ? array_values(array_filter(array_map('trim', explode(',', $markersRaw)))) : [];
        $envB64 = trim((string) $envPart);

        return [
            'ok' => true,
            'path' => $pathOut,
            'markers' => $markers,
            'git_remote' => trim((string) $remote) !== '' ? trim((string) $remote) : null,
            'compose_file' => trim((string) $composeFile) !== '' ? trim((string) $composeFile) : null,
            'env_b64' => $envB64 !== '' ? $envB64 : null,
        ];
    }
}

