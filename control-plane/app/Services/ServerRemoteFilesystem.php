<?php

namespace App\Services;

use App\Models\Server;
use RuntimeException;

/**
 * Browse / read / write paths on the remote host over SSH (executor /exec).
 * Allowed prefixes come from config; root "/" means any absolute path the SSH user can access.
 */
class ServerRemoteFilesystem
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /** True if the normalized path may not be browsed (e.g. under /mnt). */
    public static function isPathBlocked(string $path): bool
    {
        $path = self::normalizePathString($path);
        $prefixes = config('server_remote_files.blocked_path_prefixes', ['/mnt']);
        if (! is_array($prefixes)) {
            return false;
        }
        foreach ($prefixes as $prefix) {
            if (! is_string($prefix)) {
                continue;
            }
            $prefix = self::normalizePathString(trim(str_replace("\r", '', $prefix)));
            if ($prefix === '' || $prefix === '/') {
                continue;
            }
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /** Collapse slashes, trim; non-absolute or empty input becomes "/". */
    public static function normalizePathString(string $path): string
    {
        $path = trim(str_replace("\0", '', $path));
        if ($path === '' || ! str_starts_with($path, '/')) {
            return '/';
        }
        $path = (string) preg_replace('#/+#', '/', $path);
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    /** Whether $path is under $root (root "/" allows all absolute paths). */
    public static function pathMatchesAllowedRoot(string $path, string $root): bool
    {
        $root = trim($root);
        if ($root === '/') {
            return str_starts_with($path, '/');
        }
        if ($root === '') {
            return false;
        }
        $root = rtrim($root, '/');

        return $path === $root || str_starts_with($path, $root.'/');
    }

    /**
     * @return array{ok: bool, entries?: list<array{type: string, name: string, size: int}>, message?: string}
     */
    public function listDirectory(Server $server, string $absolutePath, ?array $roots = null): array
    {
        $roots = $roots ?? $this->rootsOrFail();
        $pathB64 = base64_encode($this->validateRequestPath($absolutePath));
        $rootsB64 = base64_encode($this->rootsPayloadForRemote($roots));

        $script = $this->validationPrologue($rootsB64, $this->blockedPayloadB64(), $pathB64).<<<'BASH'

[[ -d "$resolved" ]] || { echo "__ERR__not_a_directory"; exit 0; }
echo "__LIST__"
# Follow symlinks for typing: dirs (incl. symlink→dir) open as folders; broken links stay "l".
find "$resolved" -mindepth 1 -maxdepth 1 2>/dev/null | while IFS= read -r p; do
  bn=$(basename "$p")
  if [ -d "$p" ]; then echo "d	$bn	0"
  elif [ -L "$p" ]; then echo "l	$bn	0"
  elif [ -f "$p" ]; then echo "f	$bn	$(stat -c %s "$p" 2>/dev/null || echo 0)"
  else echo "o	$bn	0"
  fi
done
true
BASH;

        $result = $this->servers->execScript($server, $script, 90);
        if (! $result['ok']) {
            return ['ok' => false, 'message' => $result['message'] ?? 'Remote command failed.'];
        }

        return $this->parseListOutput($result['output'] ?? '');
    }

    /**
     * @return array{ok: bool, content?: string, binary?: bool, message?: string}
     */
    public function readFile(Server $server, string $absolutePath, ?int $maxBytes = null, ?array $roots = null): array
    {
        $roots = $roots ?? $this->rootsOrFail();
        $max = $maxBytes ?? (int) config('server_remote_files.max_read_bytes', 524_288);
        $pathB64 = base64_encode($this->validateRequestPath($absolutePath));
        $rootsB64 = base64_encode($this->rootsPayloadForRemote($roots));

        $readTail = str_replace('__MAX_BYTES__', (string) $max, <<<'BASH'

[[ -f "$resolved" ]] || { echo "__ERR__not_a_file"; exit 0; }
sz=$(stat -c %s "$resolved" 2>/dev/null || echo 0)
[[ "$sz" -le __MAX_BYTES__ ]] || { echo "__ERR__file_too_large"; exit 0; }
echo "__B64__"
base64 -w0 "$resolved" 2>/dev/null || base64 "$resolved" | tr -d '\n'
BASH);
        $script = $this->validationPrologue($rootsB64, $this->blockedPayloadB64(), $pathB64).$readTail;

        $result = $this->servers->execScript($server, $script, 90);
        if (! $result['ok']) {
            return ['ok' => false, 'message' => $result['message'] ?? 'Remote command failed.'];
        }

        $out = $result['output'] ?? '';
        if (! str_contains($out, '__B64__')) {
            return ['ok' => false, 'message' => $this->errorFromMarker($out) ?? 'Unexpected remote output.'];
        }

        $parts = explode("__B64__", $out, 2);
        $b64 = trim($parts[1] ?? '');
        $raw = base64_decode($b64, true);
        if ($raw === false) {
            return ['ok' => false, 'message' => 'Could not decode file contents.'];
        }

        $binary = ! mb_check_encoding($raw, 'UTF-8');

        return [
            'ok'      => true,
            'content' => $binary ? $b64 : $raw,
            'binary'  => $binary,
        ];
    }

    /**
     * @return array{ok: bool, message?: string}
     */
    public function writeFile(Server $server, string $absolutePath, string $utf8Content): array
    {
        $roots = $this->rootsOrFail();
        $max = (int) config('server_remote_files.max_write_bytes', 524_288);
        if (strlen($utf8Content) > $max) {
            return ['ok' => false, 'message' => 'File exceeds maximum upload size for remote save.'];
        }

        $pathB64 = base64_encode($this->validateRequestPath($absolutePath));
        $rootsB64 = base64_encode($this->rootsPayloadForRemote($roots));
        $contentB64 = base64_encode($utf8Content);
        $blockedB64 = $this->blockedPayloadB64();

        $script = <<<'BASH'
set -eu
ROOTS_B64='ROOTS_B64_PLACEHOLDER'
BLOCKED_B64='BLOCKED_B64_PLACEHOLDER'
FILE_B64='FILE_B64_PLACEHOLDER'
CONTENT_B64='CONTENT_B64_PLACEHOLDER'

check_not_blocked() {
  local target="$1"
  local blocked_raw bad bb
  blocked_raw=$(printf '%s' "$BLOCKED_B64" | base64 -d || printf '')
  while IFS= read -r bad || [[ -n "$bad" ]]; do
    bad="${bad//$'\r'/}"
    [[ -z "$bad" ]] && continue
    bb="${bad%/}"
    [[ -z "$bb" ]] && continue
    case "$target" in
      "$bb"|"$bb"/*) return 1 ;;
    esac
  done <<< "$blocked_raw"
  return 0
}

req=$(printf '%s' "$FILE_B64" | base64 -d)
[[ "$req" == /* ]] || { echo "__ERR__not_absolute"; exit 0; }
base=$(basename -- "$req")
[[ "$base" == ".." || "$base" == "." ]] && { echo "__ERR__invalid_name"; exit 0; }
parent=$(dirname -- "$req")
parent_res=$(readlink -f -- "$parent" 2>/dev/null) || { echo "__ERR__bad_parent"; exit 0; }
resolved="$parent_res/$base"

roots_raw=$(printf '%s' "$ROOTS_B64" | base64 -d || printf '')
ok=0
while IFS= read -r root || [[ -n "$root" ]]; do
  root="${root//$'\r'/}"
  [[ -z "$root" ]] && continue
  if [[ "$root" == "/" ]]; then
    if [[ "$parent_res" =~ ^/ ]]; then ok=1; break; fi
  else
    r="${root%/}"
    if [[ "$parent_res" == "$r" || "$parent_res" == "$r"/* ]]; then ok=1; break; fi
  fi
done <<< "$roots_raw"
[[ "$ok" -eq 1 ]] || { echo "__ERR__forbidden"; exit 0; }

if [[ -e "$resolved" ]]; then
  er=$(readlink -f -- "$resolved" 2>/dev/null) || { echo "__ERR__resolve"; exit 0; }
  ok2=0
  while IFS= read -r root || [[ -n "$root" ]]; do
    root="${root//$'\r'/}"
    [[ -z "$root" ]] && continue
    if [[ "$root" == "/" ]]; then
      if [[ "$er" =~ ^/ ]]; then ok2=1; break; fi
    else
      r="${root%/}"
      if [[ "$er" == "$r" || "$er" == "$r"/* ]]; then ok2=1; break; fi
    fi
  done <<< "$roots_raw"
  [[ "$ok2" -eq 1 ]] || { echo "__ERR__forbidden_target"; exit 0; }
  [[ -f "$er" ]] || { echo "__ERR__not_a_file"; exit 0; }
  resolved="$er"
fi

target_canon=$(readlink -f -- "$resolved" 2>/dev/null) || { echo "__ERR__cannot_resolve"; exit 0; }
check_not_blocked "$target_canon" || { echo "__ERR__path_blocked"; exit 0; }

tmp=$(mktemp "$parent_res/.sp_write_XXXXXX")
trap 'rm -f "$tmp"' EXIT
printf '%s' "$CONTENT_B64" | base64 -d > "$tmp"
mv -f "$tmp" "$resolved"
trap - EXIT
echo "__OK__"
BASH;

        $script = str_replace(
            ['ROOTS_B64_PLACEHOLDER', 'BLOCKED_B64_PLACEHOLDER', 'FILE_B64_PLACEHOLDER', 'CONTENT_B64_PLACEHOLDER'],
            [$rootsB64, $blockedB64, $pathB64, $contentB64],
            $script
        );

        $result = $this->servers->execScript($server, $script, 120);
        if (! $result['ok']) {
            return ['ok' => false, 'message' => $result['message'] ?? 'Remote command failed.'];
        }

        $out = trim($result['output'] ?? '');
        if (str_contains($out, '__OK__')) {
            return ['ok' => true];
        }

        return ['ok' => false, 'message' => $this->errorFromMarker($out) ?? 'Save failed on remote host.'];
    }

    /**
     * Remove a file, symlink, or directory (directories removed recursively).
     *
     * @param  list<string>|null  $roots
     * @return array{ok: bool, message?: string}
     */
    public function deletePath(Server $server, string $absolutePath, ?array $roots = null): array
    {
        $roots = $roots ?? $this->rootsOrFail();
        $pathB64 = base64_encode($this->validateRequestPath($absolutePath));
        $rootsB64 = base64_encode($this->rootsPayloadForRemote($roots));

        $script = $this->validationPrologue($rootsB64, $this->blockedPayloadB64(), $pathB64).<<<'BASH'

[[ -e "$resolved" ]] || { echo "__ERR__not_found"; exit 0; }
if [ -d "$resolved" ] && [ ! -L "$resolved" ]; then
  rm -rf "$resolved"
else
  rm -f "$resolved"
fi
echo "__OK__"
BASH;

        $result = $this->servers->execScript($server, $script, 120);
        if (! $result['ok']) {
            return ['ok' => false, 'message' => $result['message'] ?? 'Remote command failed.'];
        }

        $out = trim($result['output'] ?? '');
        if (str_contains($out, '__OK__')) {
            return ['ok' => true];
        }

        return ['ok' => false, 'message' => $this->errorFromMarker($out) ?? 'Delete failed on remote host.'];
    }

    /**
     * Create a single directory. Parent must exist and be a directory.
     *
     * @return array{ok: bool, message?: string}
     */
    public function createDirectory(Server $server, string $absolutePath): array
    {
        $roots = $this->rootsOrFail();
        $pathB64 = base64_encode($this->validateRequestPath($absolutePath));
        $rootsB64 = base64_encode($this->rootsPayloadForRemote($roots));
        $blockedB64 = $this->blockedPayloadB64();

        $script = <<<'BASH'
set -eu
ROOTS_B64='ROOTS_B64_PLACEHOLDER'
BLOCKED_B64='BLOCKED_B64_PLACEHOLDER'
REQ_B64='REQ_B64_PLACEHOLDER'

check_not_blocked() {
  local target="$1"
  local blocked_raw bad bb
  blocked_raw=$(printf '%s' "$BLOCKED_B64" | base64 -d || printf '')
  while IFS= read -r bad || [[ -n "$bad" ]]; do
    bad="${bad//$'\r'/}"
    [[ -z "$bad" ]] && continue
    bb="${bad%/}"
    [[ -z "$bb" ]] && continue
    case "$target" in
      "$bb"|"$bb"/*) return 1 ;;
    esac
  done <<< "$blocked_raw"
  return 0
}

path_allowed() {
  local target="$1"
  local roots_raw root r ok=0
  roots_raw=$(printf '%s' "$ROOTS_B64" | base64 -d || printf '')
  while IFS= read -r root || [[ -n "$root" ]]; do
    root="${root//$'\r'/}"
    [[ -z "$root" ]] && continue
    if [[ "$root" == "/" ]]; then
      if [[ "$target" =~ ^/ ]]; then ok=1; break; fi
    else
      r="${root%/}"
      if [[ "$target" == "$r" || "$target" == "$r"/* ]]; then ok=1; break; fi
    fi
  done <<< "$roots_raw"
  [[ "$ok" -eq 1 ]]
}

req=$(printf '%s' "$REQ_B64" | base64 -d)
[[ "$req" == /* ]] || { echo "__ERR__not_absolute"; exit 0; }
base=$(basename -- "$req")
[[ "$base" == ".." || "$base" == "." ]] && { echo "__ERR__invalid_name"; exit 0; }
parent=$(dirname -- "$req")
parent_res=$(readlink -f -- "$parent" 2>/dev/null) || { echo "__ERR__bad_parent"; exit 0; }
new_res=$(readlink -f -- "$req" 2>/dev/null) || { echo "__ERR__cannot_resolve"; exit 0; }

path_allowed "$parent_res" || { echo "__ERR__forbidden"; exit 0; }
path_allowed "$new_res" || { echo "__ERR__forbidden"; exit 0; }
check_not_blocked "$parent_res" || { echo "__ERR__path_blocked"; exit 0; }
check_not_blocked "$new_res" || { echo "__ERR__path_blocked"; exit 0; }

[[ -d "$parent_res" ]] || { echo "__ERR__not_a_directory"; exit 0; }
[[ ! -e "$new_res" ]] || { echo "__ERR__dest_exists"; exit 0; }

mkdir "$new_res" || { echo "__ERR__mkdir_failed"; exit 0; }
echo "__OK__"
BASH;

        $script = str_replace(
            ['ROOTS_B64_PLACEHOLDER', 'BLOCKED_B64_PLACEHOLDER', 'REQ_B64_PLACEHOLDER'],
            [$rootsB64, $blockedB64, $pathB64],
            $script
        );

        $result = $this->servers->execScript($server, $script, 90);
        if (! $result['ok']) {
            return ['ok' => false, 'message' => $result['message'] ?? 'Remote command failed.'];
        }

        $out = trim($result['output'] ?? '');
        if (str_contains($out, '__OK__')) {
            return ['ok' => true];
        }

        return ['ok' => false, 'message' => $this->errorFromMarker($out) ?? 'Could not create folder on remote host.'];
    }

    /**
     * Move / rename a path. Destination must not already exist.
     *
     * @return array{ok: bool, message?: string}
     */
    public function renamePath(Server $server, string $fromPath, string $toPath): array
    {
        $roots = $this->rootsOrFail();
        $oldB64 = base64_encode($this->validateRequestPath($fromPath));
        $newB64 = base64_encode($this->validateRequestPath($toPath));
        $rootsB64 = base64_encode($this->rootsPayloadForRemote($roots));
        $blockedB64 = $this->blockedPayloadB64();

        $script = <<<'BASH'
set -eu
ROOTS_B64='ROOTS_B64_PLACEHOLDER'
BLOCKED_B64='BLOCKED_B64_PLACEHOLDER'
OLD_B64='OLD_B64_PLACEHOLDER'
NEW_B64='NEW_B64_PLACEHOLDER'

check_not_blocked() {
  local target="$1"
  local blocked_raw bad bb
  blocked_raw=$(printf '%s' "$BLOCKED_B64" | base64 -d || printf '')
  while IFS= read -r bad || [[ -n "$bad" ]]; do
    bad="${bad//$'\r'/}"
    [[ -z "$bad" ]] && continue
    bb="${bad%/}"
    [[ -z "$bb" ]] && continue
    case "$target" in
      "$bb"|"$bb"/*) return 1 ;;
    esac
  done <<< "$blocked_raw"
  return 0
}

path_allowed() {
  local target="$1"
  local roots_raw root r ok=0
  roots_raw=$(printf '%s' "$ROOTS_B64" | base64 -d || printf '')
  while IFS= read -r root || [[ -n "$root" ]]; do
    root="${root//$'\r'/}"
    [[ -z "$root" ]] && continue
    if [[ "$root" == "/" ]]; then
      if [[ "$target" =~ ^/ ]]; then ok=1; break; fi
    else
      r="${root%/}"
      if [[ "$target" == "$r" || "$target" == "$r"/* ]]; then ok=1; break; fi
    fi
  done <<< "$roots_raw"
  [[ "$ok" -eq 1 ]]
}

old_req=$(printf '%s' "$OLD_B64" | base64 -d)
new_req=$(printf '%s' "$NEW_B64" | base64 -d)
[[ "$old_req" == /* ]] || { echo "__ERR__not_absolute"; exit 0; }
[[ "$new_req" == /* ]] || { echo "__ERR__not_absolute"; exit 0; }

old_res=$(readlink -f -- "$old_req" 2>/dev/null) || { echo "__ERR__cannot_resolve"; exit 0; }
path_allowed "$old_res" || { echo "__ERR__forbidden"; exit 0; }
check_not_blocked "$old_res" || { echo "__ERR__path_blocked"; exit 0; }

new_base=$(basename -- "$new_req")
[[ "$new_base" == ".." || "$new_base" == "." ]] && { echo "__ERR__invalid_name"; exit 0; }
new_res=$(readlink -f -- "$new_req" 2>/dev/null) || { echo "__ERR__cannot_resolve"; exit 0; }
path_allowed "$new_res" || { echo "__ERR__forbidden"; exit 0; }
check_not_blocked "$new_res" || { echo "__ERR__path_blocked"; exit 0; }

[[ -e "$old_res" ]] || { echo "__ERR__not_found"; exit 0; }
[[ -e "$new_res" ]] && { echo "__ERR__dest_exists"; exit 0; }

mv "$old_res" "$new_res"
echo "__OK__"
BASH;

        $script = str_replace(
            ['ROOTS_B64_PLACEHOLDER', 'BLOCKED_B64_PLACEHOLDER', 'OLD_B64_PLACEHOLDER', 'NEW_B64_PLACEHOLDER'],
            [$rootsB64, $blockedB64, $oldB64, $newB64],
            $script
        );

        $result = $this->servers->execScript($server, $script, 120);
        if (! $result['ok']) {
            return ['ok' => false, 'message' => $result['message'] ?? 'Remote command failed.'];
        }

        $out = trim($result['output'] ?? '');
        if (str_contains($out, '__OK__')) {
            return ['ok' => true];
        }

        return ['ok' => false, 'message' => $this->errorFromMarker($out) ?? 'Rename failed on remote host.'];
    }

    /** @return list<string> */
    public function allowedRoots(): array
    {
        $r = config('server_remote_files.allowed_roots', []);

        return is_array($r) ? array_values(array_filter($r, fn ($x) => is_string($x) && $x !== '')) : [];
    }

    /**
     * @return list<string>
     */
    private function rootsOrFail(): array
    {
        $roots = $this->allowedRoots();
        if ($roots === []) {
            throw new RuntimeException('Remote file browsing is not enabled on this sshship instance.');
        }

        return $roots;
    }

    /**
     * @param  list<string>  $roots
     */
    private function rootsPayloadForRemote(array $roots): string
    {
        return implode("\n", $roots)."\n";
    }

    private function blockedPayloadB64(): string
    {
        return base64_encode($this->blockedPrefixesPayloadForRemote());
    }

    private function blockedPrefixesPayloadForRemote(): string
    {
        $p = config('server_remote_files.blocked_path_prefixes', ['/mnt']);
        if (! is_array($p)) {
            return "/mnt\n";
        }
        $lines = array_values(array_filter(array_map(
            fn ($x) => is_string($x) ? trim(str_replace("\r", '', $x)) : '',
            $p
        ), fn (string $x) => $x !== '' && $x !== '/'));

        return ($lines === [] ? '' : implode("\n", $lines))."\n";
    }

    private function validateRequestPath(string $path): string
    {
        return self::normalizePathString($path);
    }

    private function validationPrologue(string $rootsB64, string $blockedB64, string $pathB64): string
    {
        $tpl = <<<'BASH'
set -eu
ROOTS_B64='ROOTS_B64_PLACEHOLDER'
BLOCKED_B64='BLOCKED_B64_PLACEHOLDER'
REQ_B64='REQ_B64_PLACEHOLDER'

check_not_blocked() {
  local target="$1"
  local blocked_raw bad bb
  blocked_raw=$(printf '%s' "$BLOCKED_B64" | base64 -d || printf '')
  while IFS= read -r bad || [[ -n "$bad" ]]; do
    bad="${bad//$'\r'/}"
    [[ -z "$bad" ]] && continue
    bb="${bad%/}"
    [[ -z "$bb" ]] && continue
    case "$target" in
      "$bb"|"$bb"/*) return 1 ;;
    esac
  done <<< "$blocked_raw"
  return 0
}

req=$(printf '%s' "$REQ_B64" | base64 -d)
[[ "$req" == /* ]] || { echo "__ERR__not_absolute"; exit 0; }
resolved=$(readlink -f -- "$req" 2>/dev/null) || { echo "__ERR__cannot_resolve"; exit 0; }
roots_raw=$(printf '%s' "$ROOTS_B64" | base64 -d || printf '')
ok=0
while IFS= read -r root || [[ -n "$root" ]]; do
  root="${root//$'\r'/}"
  [[ -z "$root" ]] && continue
  if [[ "$root" == "/" ]]; then
    if [[ "$resolved" =~ ^/ ]]; then ok=1; break; fi
  else
    r="${root%/}"
    if [[ "$resolved" == "$r" || "$resolved" == "$r"/* ]]; then ok=1; break; fi
  fi
done <<< "$roots_raw"
[[ "$ok" -eq 1 ]] || { echo "__ERR__forbidden"; exit 0; }
check_not_blocked "$resolved" || { echo "__ERR__path_blocked"; exit 0; }

BASH;

        return str_replace(
            ['ROOTS_B64_PLACEHOLDER', 'BLOCKED_B64_PLACEHOLDER', 'REQ_B64_PLACEHOLDER'],
            [$rootsB64, $blockedB64, $pathB64],
            $tpl
        );
    }

    /**
     * @return array{ok: bool, entries?: list<array{type: string, name: string, size: int}>, message?: string}
     */
    private function parseListOutput(string $output): array
    {
        if (! str_contains($output, '__LIST__')) {
            return ['ok' => false, 'message' => $this->errorFromMarker($output) ?? 'Unexpected remote output.'];
        }

        $after = explode('__LIST__', $output, 2)[1] ?? '';
        $lines = preg_split('/\r\n|\r|\n/', trim($after)) ?: [];
        $entries = [];

        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $parts = explode("\t", $line, 3);
            if (count($parts) < 2) {
                continue;
            }
            $type = $parts[0];
            $name = $parts[1];
            $size = isset($parts[2]) ? (int) $parts[2] : 0;
            if (! in_array($type, ['d', 'f', 'l', 'o'], true) || $name === '' || str_contains($name, '/')) {
                continue;
            }
            $entries[] = ['type' => $type, 'name' => $name, 'size' => $size];
        }

        usort($entries, function ($a, $b) {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'd' ? -1 : ($b['type'] === 'd' ? 1 : strcmp($a['type'], $b['type']));
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return ['ok' => true, 'entries' => $entries];
    }

    private function errorFromMarker(string $output): ?string
    {
        if (preg_match('/__ERR__([a-z_]+)/', $output, $m)) {
            return match ($m[1]) {
                'not_absolute' => 'Path must be absolute.',
                'forbidden', 'forbidden_target' => 'Path is outside allowed directories on the server.',
                'cannot_resolve', 'bad_parent', 'resolve' => 'Path could not be resolved on the server.',
                'not_a_directory' => 'Not a directory.',
                'not_a_file' => 'Not a regular file.',
                'file_too_large' => 'File is too large to load in the editor.',
                'invalid_name' => 'Invalid file name.',
                'path_blocked' => 'This path is hidden in the file browser. Use Terminal for full access.',
                'not_found' => 'Path does not exist on the server.',
                'dest_exists' => 'A file or folder with that name already exists.',
                'mkdir_failed' => 'Could not create folder (check permissions).',
                default => 'Remote error: '.$m[1],
            };
        }

        return null;
    }
}
