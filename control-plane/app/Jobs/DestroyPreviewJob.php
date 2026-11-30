<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\PreviewEnvironment;
use App\Services\Executor\ExecutorClient;
use App\Services\Previews\PreviewService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Stops a preview's app, removes its vhost, certificate and folder, then frees its port.
 */
class DestroyPreviewJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 3;

    public function __construct(public int $previewId) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        // Never tear down while a deploy of the same preview is still running.
        return [(new WithoutOverlapping('preview:'.$this->previewId))->releaseAfter(30)->expireAfter(3700)];
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(PreviewService $previews, ExecutorClient $executor): void
    {
        $preview = PreviewEnvironment::query()->with(['project', 'server'])->find($this->previewId);
        if (! $preview || $preview->status !== PreviewEnvironment::STATUS_DESTROYING || ! $preview->project) {
            return;
        }

        $server = $preview->server;
        if ($server) {
            $res = $executor->exec($server->executorSshPayload(), $previews->teardownScript($preview, $server), 240);
            $output = (string) ($res['output'] ?? '');
            if (! str_contains($output, 'SSHSHIP_PREVIEW_DESTROYED')) {
                $preview->forceFill([
                    'error_message' => 'Cleanup on the server did not finish: '
                        .trim(mb_substr($res['message'] ?? $output, -400)),
                ])->save();

                if ($this->attempts() < $this->tries) {
                    $this->release(120);

                    return;
                }

                // Leave it in "destroying" so the hourly prune retries and the dashboard shows the error.
                AuditLog::record('preview.destroy_failed', $preview, ['pr_number' => $preview->pr_number]);

                return;
            }
        }

        $preview->forceFill([
            'status'        => PreviewEnvironment::STATUS_DESTROYED,
            'destroyed_at'  => now(),
            'port'          => null,
            'error_message' => null,
        ])->save();

        AuditLog::record('preview.destroyed', $preview, ['pr_number' => $preview->pr_number]);

        PostPreviewCommentJob::dispatch($preview->id);
    }
}
