<?php

namespace App\Jobs;

use App\Models\PreviewEnvironment;
use App\Services\Previews\PullRequestCommenter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PostPreviewCommentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $previewId) {}

    public function handle(PullRequestCommenter $commenter): void
    {
        $preview = PreviewEnvironment::query()->with('project')->find($this->previewId);
        if ($preview && $preview->project) {
            $commenter->sync($preview);
        }
    }
}
