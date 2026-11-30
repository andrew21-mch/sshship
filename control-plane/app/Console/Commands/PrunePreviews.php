<?php

namespace App\Console\Commands;

use App\Jobs\DestroyPreviewJob;
use App\Models\PreviewEnvironment;
use App\Services\Previews\PreviewService;
use Illuminate\Console\Command;

/**
 * Removes previews nobody has pushed to for the project's preview_ttl_days, and retries
 * teardowns that did not finish (server offline, sudo prompt, …).
 */
class PrunePreviews extends Command
{
    protected $signature = 'previews:prune';

    protected $description = 'Remove idle pull-request previews and retry unfinished teardowns';

    public function handle(PreviewService $previews): int
    {
        $idle = 0;
        PreviewEnvironment::query()
            ->with('project')
            ->whereIn('status', [
                PreviewEnvironment::STATUS_READY,
                PreviewEnvironment::STATUS_FAILED,
            ])
            ->chunkById(100, function ($chunk) use ($previews, &$idle) {
                foreach ($chunk as $preview) {
                    $ttl = max(1, (int) ($preview->project?->preview_ttl_days ?: 7));
                    $last = $preview->last_activity_at ?? $preview->updated_at;
                    if ($last && $last->lt(now()->subDays($ttl))) {
                        $previews->destroy($preview, 'idle');
                        $idle++;
                    }
                }
            });

        $retried = 0;
        PreviewEnvironment::query()
            ->where('status', PreviewEnvironment::STATUS_DESTROYING)
            ->where('updated_at', '<', now()->subHour())
            ->chunkById(100, function ($chunk) use (&$retried) {
                foreach ($chunk as $preview) {
                    $preview->touch();
                    DestroyPreviewJob::dispatch($preview->id);
                    $retried++;
                }
            });

        $this->info("Idle previews removed: {$idle}; teardowns retried: {$retried}");

        return self::SUCCESS;
    }
}
