<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\GithubRunner;
use App\Services\GithubActionsRunnerApi;
use App\Services\ServerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProvisionGithubRunnerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 360;

    public function __construct(public int $githubRunnerId) {}

    public function handle(ServerService $serverService, GithubActionsRunnerApi $githubApi): void
    {
        $runner = GithubRunner::query()->with('server')->find($this->githubRunnerId);

        if (! $runner || ! $runner->server) {
            return;
        }

        if (! in_array($runner->status, [GithubRunner::STATUS_PENDING, GithubRunner::STATUS_ERROR], true)) {
            return;
        }

        $runner->forceFill([
            'status' => GithubRunner::STATUS_PROVISIONING,
            'provision_output' => null,
        ])->save();

        $registrationToken = null;

        try {
            $registrationToken = $githubApi->createRegistrationToken($runner)['token'];
            $script = $this->buildInstallScript($runner, $registrationToken);
            $result = $serverService->execScript($runner->server, $script, timeoutSeconds: 300);
            $output = $this->scrubSecrets(trim($result['output'] ?? ''), $registrationToken, (string) $runner->github_pat);

            if ($result['ok'] && str_contains($output, 'STATUS=ok')) {
                $githubRunnerId = $githubApi->findRunnerIdByName($runner);

                $runner->forceFill([
                    'status' => GithubRunner::STATUS_ACTIVE,
                    'github_runner_id' => $githubRunnerId,
                    'provision_output' => substr($output, -4000),
                    'provisioned_at' => now(),
                ])->save();

                AuditLog::record('github_runner.provisioned', $runner, [
                    'server' => $runner->server->name,
                    'scope' => $runner->scope,
                ]);
            } else {
                $runner->forceFill([
                    'status' => GithubRunner::STATUS_ERROR,
                    'provision_output' => substr($output !== '' ? $output : ($result['message'] ?? 'Provisioning failed'), -4000),
                ])->save();

                AuditLog::record('github_runner.failed', $runner, [
                    'stage' => 'exec',
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('github runner provisioning failed', [
                'github_runner_id' => $runner->id,
                'error' => $e->getMessage(),
            ]);

            $safeMessage = $this->scrubSecrets($e->getMessage(), $registrationToken, (string) ($runner->github_pat ?? ''));

            $runner->forceFill([
                'status' => GithubRunner::STATUS_ERROR,
                'provision_output' => substr($safeMessage, -4000),
            ])->save();

            AuditLog::record('github_runner.failed', $runner, [
                'stage' => 'exception',
            ]);

            throw $e;
        } finally {
            unset($registrationToken);
        }
    }

    private function buildInstallScript(GithubRunner $runner, string $registrationToken): string
    {
        $installPath = rtrim($runner->install_path, '/');
        $installPathArg = escapeshellarg($installPath);
        $githubUrl = escapeshellarg($runner->github_url);
        $runnerName = escapeshellarg($runner->runner_name);
        $labels = escapeshellarg($runner->labelsCsv() !== '' ? $runner->labelsCsv() : 'self-hosted,linux,sshship');
        $tokenEsc = str_replace("'", "'\\''", $registrationToken);

        return <<<BASH
set -euo pipefail

INSTALL_DIR={$installPathArg}
GITHUB_URL={$githubUrl}
RUNNER_NAME={$runnerName}
LABELS={$labels}
REG_TOKEN='{$tokenEsc}'

echo "[1/7] Detecting architecture..."
ARCH=\$(uname -m)
case "\$ARCH" in
  x86_64)  RUNNER_ARCH="x64" ;;
  aarch64) RUNNER_ARCH="arm64" ;;
  armv7l)  RUNNER_ARCH="arm" ;;
  *)       echo "Unsupported architecture: \$ARCH"; exit 1 ;;
esac

echo "[2/7] Resolving latest actions/runner release..."
TAG=\$(curl -fsSL https://api.github.com/repos/actions/runner/releases/latest | sed -n 's/.*"tag_name": *"v\\([^"]*\\)".*/\\1/p' | head -n1)
if [ -z "\$TAG" ]; then
  echo "Failed to resolve actions/runner version"
  exit 1
fi
echo "Using runner version \$TAG"

echo "[3/7] Preparing install directory..."
mkdir -p "\$INSTALL_DIR"
cd "\$INSTALL_DIR"

if [ -f ./svc.sh ]; then
  ./svc.sh stop || true
  ./svc.sh uninstall || true
fi

# Clear previous config if present (fresh registration)
rm -rf ./bin ./externals ./.runner ./.credentials ./.credentials_rsaparams ./.path ./.env ./_work 2>/dev/null || true
find . -maxdepth 1 -type f ! -name '*.tar.gz' -delete 2>/dev/null || true

TARBALL="actions-runner-linux-\${RUNNER_ARCH}-\${TAG}.tar.gz"
curl -fsSL -o "\$TARBALL" "https://github.com/actions/runner/releases/download/v\${TAG}/\${TARBALL}"
tar xzf "\$TARBALL"
rm -f "\$TARBALL"

echo "[4/7] Configuring runner..."
./config.sh --unattended \\
  --url "\$GITHUB_URL" \\
  --token "\$REG_TOKEN" \\
  --name "\$RUNNER_NAME" \\
  --labels "\$LABELS" \\
  --work "_work" \\
  --replace

echo "[5/7] Installing systemd service..."
./svc.sh install
./svc.sh start

echo "[6/7] Verifying runner service..."
sleep 2
if ./svc.sh status >/dev/null 2>&1 || systemctl is-active --quiet "actions.runner."* 2>/dev/null; then
  echo "[7/7] Runner is active"
  echo "STATUS=ok"
else
  echo "Runner service did not start"
  journalctl -u 'actions.runner.*' -n 40 --no-pager || true
  exit 1
fi
BASH;
    }

    private function scrubSecrets(string $text, ?string $registrationToken, string $pat): string
    {
        if ($registrationToken !== null && $registrationToken !== '') {
            $text = str_replace($registrationToken, '[redacted-registration-token]', $text);
        }
        if ($pat !== '') {
            $text = str_replace($pat, '[redacted-pat]', $text);
        }

        return $text;
    }
}
