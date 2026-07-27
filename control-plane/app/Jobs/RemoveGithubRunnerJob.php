<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\GithubRunner;
use App\Services\GithubActionsRunnerApi;
use App\Services\ServerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class RemoveGithubRunnerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 240;

    public function __construct(public int $githubRunnerId) {}

    public function handle(ServerService $serverService, GithubActionsRunnerApi $githubApi): void
    {
        $runner = GithubRunner::query()->with('server')->find($this->githubRunnerId);

        if (! $runner) {
            return;
        }

        $runner->forceFill(['status' => GithubRunner::STATUS_REMOVING])->save();

        $removeToken = null;
        $outputParts = [];

        try {
            try {
                $removeToken = $githubApi->createRemoveToken($runner)['token'];
            } catch (\Throwable $e) {
                $outputParts[] = 'remove-token: '.$e->getMessage();
                Log::warning('github runner remove-token failed', [
                    'github_runner_id' => $runner->id,
                    'error' => $e->getMessage(),
                ]);
            }

            if ($runner->server) {
                $script = $this->buildRemoveScript($runner, $removeToken);
                $result = $serverService->execScript($runner->server, $script, timeoutSeconds: 180);
                $chunk = trim($result['output'] ?? $result['message'] ?? '');
                if ($chunk !== '') {
                    $outputParts[] = $chunk;
                }
            }
        } catch (\Throwable $e) {
            $outputParts[] = $e->getMessage();
            Log::warning('github runner removal SSH failed', [
                'github_runner_id' => $runner->id,
                'error' => $e->getMessage(),
            ]);
        }

        $safeOutput = $this->scrubSecrets(
            implode("\n", $outputParts),
            $removeToken,
            (string) ($runner->github_pat ?? '')
        );

        AuditLog::record('github_runner.removed', $runner, [
            'name' => $runner->name,
            'server' => $runner->server?->name,
            'cleanup_output' => substr($safeOutput, -2000),
        ]);

        $runner->delete();
        unset($removeToken);
    }

    private function buildRemoveScript(GithubRunner $runner, ?string $removeToken): string
    {
        $installPath = escapeshellarg(rtrim($runner->install_path, '/'));
        $tokenEsc = $removeToken !== null && $removeToken !== ''
            ? str_replace("'", "'\\''", $removeToken)
            : '';

        $tokenLine = $tokenEsc !== ''
            ? "REMOVE_TOKEN='{$tokenEsc}'"
            : "REMOVE_TOKEN=''";

        return <<<BASH
set -euo pipefail
INSTALL_DIR={$installPath}
{$tokenLine}

if [ ! -d "\$INSTALL_DIR" ]; then
  echo "Install directory missing; nothing to uninstall"
  echo "STATUS=ok"
  exit 0
fi

cd "\$INSTALL_DIR"

if [ -f ./svc.sh ]; then
  ./svc.sh stop || true
  ./svc.sh uninstall || true
fi

if [ -f ./config.sh ] && [ -n "\$REMOVE_TOKEN" ]; then
  ./config.sh remove --token "\$REMOVE_TOKEN" --unattended || true
fi

# Leave binaries but drop credentials/config so the host is deregistered
rm -f .runner .credentials .credentials_rsaparams .path .env 2>/dev/null || true
echo "STATUS=ok"
BASH;
    }

    private function scrubSecrets(string $text, ?string $removeToken, string $pat): string
    {
        if ($removeToken !== null && $removeToken !== '') {
            $text = str_replace($removeToken, '[redacted-remove-token]', $text);
        }
        if ($pat !== '') {
            $text = str_replace($pat, '[redacted-pat]', $text);
        }

        return $text;
    }
}
