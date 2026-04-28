<?php

namespace App\Jobs;

use App\Models\ComplianceScan;
use App\Models\ComplianceScanItem;
use App\Models\ComplianceScanPolicyViolation;
use App\Models\Project;
use App\Services\Compliance\CompliancePolicyService;
use App\Services\Executor\ExecutorClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RunComplianceScanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $scanId) {}

    public function handle(ExecutorClient $executor, CompliancePolicyService $policy): void
    {
        $scan = ComplianceScan::query()->find($this->scanId);
        if (! $scan) {
            return;
        }

        $project = Project::query()->with('server')->find($scan->project_id);
        if (! $project || ! $project->server) {
            $scan->update(['status' => 'failed', 'message' => 'Project/server not found.', 'finished_at' => now()]);
            return;
        }

        $scan->update(['status' => 'running', 'started_at' => now(), 'message' => null]);

        $payload = $project->server->executorSshPayload();
        $deployPath = trim((string) $project->deploy_path);

        if ($deployPath === '') {
            $scan->update(['status' => 'failed', 'message' => 'Project deploy path is empty.', 'finished_at' => now()]);
            return;
        }

        $script = str_replace('__APP_DIR_ESC__', $this->bashSingleQuote($deployPath), self::SCRIPT);
        $res = $executor->exec($payload, $script, 120);

        if (! ($res['ok'] ?? false)) {
            $out = trim((string) ($res['output'] ?? ''));
            $tail = $out !== '' ? mb_substr($out, max(0, mb_strlen($out) - 900)) : '';
            $scan->update([
                'status' => 'failed',
                'message' => trim(implode("\n", array_filter([
                    (string) ($res['message'] ?? 'Compliance scan failed.'),
                    $tail !== '' ? '--- output ---' : null,
                    $tail !== '' ? $tail : null,
                ]))),
                'finished_at' => now(),
            ]);
            return;
        }

        $out = (string) ($res['output'] ?? '');
        $marker = "__COMPLIANCE_JSON__\n";
        $pos = strrpos($out, $marker);
        if ($pos === false) {
            $scan->update([
                'status' => 'failed',
                'message' => 'Scanner did not return JSON output.',
                'finished_at' => now(),
            ]);
            return;
        }

        $json = trim(substr($out, $pos + strlen($marker)));
        $items = json_decode($json, true);
        if (! is_array($items)) {
            $scan->update([
                'status' => 'failed',
                'message' => 'Invalid JSON returned by scanner.',
                'finished_at' => now(),
            ]);
            return;
        }

        // Replace existing results if re-run (safety)
        ComplianceScanItem::query()->where('scan_id', $scan->id)->delete();
        ComplianceScanPolicyViolation::query()->where('scan_id', $scan->id)->delete();

        $total = 0;
        $unknown = 0;
        $flagged = 0;

        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = (string) ($row['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $license = isset($row['license']) ? (string) $row['license'] : null;
            $eval = $policy->evaluate($license);

            $isFlagged = (bool) ($eval['flag'] ?? false);
            if (! $eval['normalized_license']) {
                $unknown++;
            }
            if ($isFlagged) {
                $flagged++;
            }

            $item = ComplianceScanItem::query()->create([
                'scan_id' => $scan->id,
                'ecosystem' => (string) ($row['ecosystem'] ?? 'unknown'),
                'name' => $name,
                'version' => isset($row['version']) ? (string) $row['version'] : null,
                'license' => $eval['normalized_license'] ?? $license,
                'license_source' => isset($row['license_source']) ? (string) $row['license_source'] : null,
                'homepage' => isset($row['homepage']) ? (string) $row['homepage'] : null,
                'repository' => isset($row['repository']) ? (string) $row['repository'] : null,
                'path' => isset($row['path']) ? (string) $row['path'] : null,
                'is_flagged' => $isFlagged,
                'flag_reason' => $eval['reason'] ?? null,
            ]);

            if ($isFlagged) {
                ComplianceScanPolicyViolation::query()->create([
                    'scan_id' => $scan->id,
                    'item_id' => $item->id,
                    'rule' => (string) ($eval['rule'] ?? 'custom'),
                    'severity' => (string) ($eval['severity'] ?? 'warn'),
                    'message' => (string) ($eval['reason'] ?? 'Policy violation.'),
                ]);
            }

            $total++;
        }

        $scan->update([
            'status' => 'succeeded',
            'packages_total' => $total,
            'packages_unknown_license' => $unknown,
            'packages_flagged' => $flagged,
            'finished_at' => now(),
        ]);
    }

    public function failed(\Throwable $e): void
    {
        try {
            ComplianceScan::query()->where('id', $this->scanId)->update([
                'status' => 'failed',
                'message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
        } catch (\Throwable) {
            // ignore
        }

        Log::warning('Compliance scan job failed', ['scan_id' => $this->scanId, 'error' => $e->getMessage()]);
    }

    private const SCRIPT = <<<'BASH'
set -euo pipefail

APP_DIR=__APP_DIR_ESC__
if [ -z "$APP_DIR" ]; then
  echo "ERROR: deploy_path is empty" >&2
  exit 2
fi
if [ ! -d "$APP_DIR" ]; then
  echo "ERROR: deploy_path does not exist: $APP_DIR" >&2
  exit 2
fi
cd "$APP_DIR"

have() { command -v "$1" >/dev/null 2>&1; }

try_install() {
  # Best-effort install when passwordless sudo is available.
  # We only try the common packages needed for scanning.
  if ! command -v sudo >/dev/null 2>&1; then return 1; fi
  if ! sudo -n true >/dev/null 2>&1; then return 1; fi

  if command -v apt-get >/dev/null 2>&1; then
    sudo -n apt-get update -y >/dev/null 2>&1 || true
    # python3 for parsing, coreutils for base utils, nodejs/npm for richer JS license scans (when possible)
    sudo -n apt-get install -y python3 coreutils nodejs npm >/dev/null 2>&1 || true
    return 0
  fi
  if command -v yum >/dev/null 2>&1; then
    sudo -n yum install -y python3 coreutils nodejs npm >/dev/null 2>&1 || true
    return 0
  fi
  if command -v dnf >/dev/null 2>&1; then
    sudo -n dnf install -y python3 coreutils nodejs npm >/dev/null 2>&1 || true
    return 0
  fi
  return 1
}

emit_npm_license_checker() {
  # Uses license-checker via npx to get full dependency license inventory (best-effort).
  # Requires node/npm (npx).
  if [ ! -f "package.json" ] || [ ! -f "package-lock.json" ]; then
    return 1
  fi

  if ! have node || ! have npm; then
    try_install || true
  fi
  if ! have node || ! have npm; then
    return 1
  fi
  if ! have npx; then
    return 1
  fi

  set +e
  # --yes avoids prompts; --production focuses on runtime deps (smaller, safer)
  LCJSON="$(npx --yes license-checker --json --production 2>/dev/null)"
  RC=$?
  set -e

  if [ "$RC" != "0" ] || [ -z "$LCJSON" ]; then
    return 1
  fi

  if ! have python3; then
    try_install || true
  fi
  if ! have python3; then
    return 1
  fi

  python3 - <<'PY' "$LCJSON"
import json, sys

raw = sys.argv[1]
data = json.loads(raw) if raw else {}
items = []

def to_str(v):
    if v is None:
        return None
    if isinstance(v, str):
        return v
    return str(v)

for key, meta in (data or {}).items():
    if not isinstance(meta, dict):
        continue
    # key looks like: "react@18.2.0" or "@scope/pkg@1.2.3"
    name = key
    version = None
    if "@" in key:
        # split on last @ to keep scoped package names intact
        i = key.rfind("@")
        if i > 0:
            name = key[:i]
            version = key[i+1:] or None

    lic = meta.get("licenses")
    # license-checker may return array or string
    if isinstance(lic, list):
        lic = " OR ".join([str(x) for x in lic if x])

    repo = meta.get("repository")
    items.append({
        "ecosystem": "npm",
        "name": to_str(name),
        "version": to_str(version),
        "license": to_str(lic),
        "license_source": "license-checker",
        "homepage": to_str(meta.get("homepage")),
        "repository": to_str(repo),
        "path": to_str(meta.get("path")),
    })

print("__COMPLIANCE_JSON__")
print(json.dumps(items, ensure_ascii=False))
PY

  exit 0
}

emit_py() {
  if ! have python3; then
    try_install || true
  fi

  if ! have python3; then
    echo "ERROR: python3 is not available on this server, and auto-install failed (no passwordless sudo or unsupported package manager)." >&2
    echo "__COMPLIANCE_JSON__"
    echo "[]"
    exit 2
  fi

  python3 - <<'PY'
import json, os, sys

items = []

def add(ecosystem, name, version=None, license=None, source=None, homepage=None, repo=None, path=None):
    items.append({
        "ecosystem": ecosystem,
        "name": name,
        "version": version,
        "license": license,
        "license_source": source,
        "homepage": homepage,
        "repository": repo,
        "path": path,
    })

# Composer (best effort): composer licenses, else composer.lock
if os.path.exists("composer.json"):
    if os.path.exists("vendor/autoload.php"):
        # vendor present: the most accurate way is `composer licenses`
        pass

if os.path.exists("composer.lock"):
    try:
        lock = json.load(open("composer.lock", "r", encoding="utf-8"))
        for sec in ("packages", "packages-dev"):
            for p in lock.get(sec, []) or []:
                name = p.get("name")
                if not name:
                    continue
                version = p.get("version")
                lic = None
                lics = p.get("license")
                if isinstance(lics, list) and lics:
                    lic = " OR ".join([str(x) for x in lics if x])
                add("composer", name, version=version, license=lic, source="lockfile",
                    homepage=p.get("homepage"),
                    repo=(p.get("source") or {}).get("url") if isinstance(p.get("source"), dict) else None,
                    path="composer.lock")
    except Exception:
        pass

# npm package-lock.json (npm v7+ has "packages" section; names may be missing except root)
if os.path.exists("package-lock.json"):
    try:
        lock = json.load(open("package-lock.json", "r", encoding="utf-8"))
        pkgs = lock.get("packages")

        def infer_name_from_path(pth: str):
            # pth examples:
            #   "" (root)
            #   "node_modules/@swc/helpers"
            #   "node_modules/react"
            #   "node_modules/foo/node_modules/bar"
            if not pth:
                return lock.get("name") or None
            if "node_modules/" not in pth:
                return None
            seg = pth.split("node_modules/")[-1].strip("/")
            if not seg:
                return None
            # handle scoped packages
            parts = [p for p in seg.split("/") if p]
            if len(parts) >= 2 and parts[0].startswith("@"):
                return parts[0] + "/" + parts[1]
            return parts[0] if parts else None

        def read_pkg_json_for_path(pth: str):
            # Try to read license/homepage/repository from installed node_modules.
            # Root uses ./package.json.
            if pth == "" or pth is None:
                f = "package.json"
            else:
                f = os.path.join(pth, "package.json")
            if not os.path.exists(f):
                return None
            try:
                data = json.load(open(f, "r", encoding="utf-8"))
            except Exception:
                return None

            lic = data.get("license")
            # sometimes it's { "type": "MIT" }
            if isinstance(lic, dict):
                lic = lic.get("type") or lic.get("name")
            home = data.get("homepage")
            repo = data.get("repository")
            if isinstance(repo, dict):
                repo = repo.get("url")
            return {
                "license": lic,
                "homepage": home,
                "repository": repo,
            }

        if isinstance(pkgs, dict):
            for pth, meta in pkgs.items():
                if not isinstance(meta, dict):
                    continue
                name = meta.get("name") or infer_name_from_path(pth)
                if not name or name == "":
                    continue

                version = meta.get("version")
                lic = meta.get("license")
                src = "lockfile"
                home = meta.get("homepage")
                repo = meta.get("repository")

                # If node_modules exists, prefer installed metadata (more accurate)
                if os.path.isdir("node_modules"):
                    info = read_pkg_json_for_path(pth)
                    if info:
                        if info.get("license"):
                            lic = info.get("license")
                            src = "node_modules"
                        if info.get("homepage") and not home:
                            home = info.get("homepage")
                        if info.get("repository") and not repo:
                            repo = info.get("repository")

                add("npm", name, version=version, license=lic, source=src,
                    homepage=home, repo=repo, path="package-lock.json:"+pth)
        else:
            # fallback: dependencies tree (less metadata)
            deps = lock.get("dependencies") or {}
            def walk(d):
                if not isinstance(d, dict):
                    return
                for n, meta in d.items():
                    if not isinstance(meta, dict):
                        continue
                    add("npm", n, version=meta.get("version"), license=meta.get("license"), source="lockfile",
                        path="package-lock.json:dependencies")
                    walk(meta.get("dependencies"))
            walk(deps)
    except Exception:
        pass

print("__COMPLIANCE_JSON__")
print(json.dumps(items, ensure_ascii=False))
PY
}

# If composer is present and vendor is installed, use composer licenses (more accurate),
# then fall back to python lock parsing for other ecosystems.
if [ -f "composer.json" ] && [ -f "vendor/autoload.php" ] && have composer; then
  set +e
  CJ="$(composer licenses --format=json --no-interaction 2>/dev/null)"
  RC=$?
  set -e
  if [ "$RC" = "0" ] && [ -n "$CJ" ]; then
    python3 - <<'PY' "$CJ"
import json, sys

raw = sys.argv[1]
data = json.loads(raw) if raw else {}
items = []
for name, meta in (data or {}).items():
    if not isinstance(meta, dict):
        continue
    lic = meta.get("license")
    if isinstance(lic, list):
        lic = " OR ".join([str(x) for x in lic if x])
    items.append({
        "ecosystem": "composer",
        "name": name,
        "version": meta.get("version"),
        "license": lic,
        "license_source": "tool",
        "homepage": meta.get("homepage"),
        "repository": meta.get("source"),
        "path": "composer licenses",
    })
print("__COMPLIANCE_JSON__")
print(json.dumps(items, ensure_ascii=False))
PY
    exit 0
  fi
fi

# Prefer richer JS scanning first (when possible)
emit_npm_license_checker || true

# Default best-effort scanner (lockfile/node_modules parsing)
emit_py
BASH;

    private function bashSingleQuote(string $value): string
    {
        // Safely embed arbitrary string in bash: 'foo'"'"'bar'
        return "'".str_replace("'", "'\"'\"'", $value)."'";
    }
}

