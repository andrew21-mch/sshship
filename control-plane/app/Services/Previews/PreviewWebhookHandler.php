<?php

namespace App\Services\Previews;

use App\Models\PreviewEnvironment;
use App\Models\Project;
use App\Services\PlanLimits;
use Illuminate\Http\Response;

/**
 * Shared GitHub/GitLab handling of pull/merge request events (signature already verified).
 */
class PreviewWebhookHandler
{
    public function __construct(
        private readonly PreviewService $previews,
        private readonly PullRequestCommenter $commenter,
    ) {}

    public function handle(Project $project, ?PullRequestEvent $event): Response
    {
        if ($event === null) {
            return response('Invalid pull request payload', 400);
        }

        $existing = PreviewEnvironment::query()
            ->where('project_id', $project->id)
            ->where('provider', $event->provider)
            ->where('pr_number', $event->number)
            ->first();

        // Closing (or going back to draft) always cleans up, even if previews were turned off since.
        if ($event->action === PullRequestEvent::ACTION_CLOSE || ($event->draft && $existing?->isActive())) {
            if ($existing && $existing->isActive() && $existing->status !== PreviewEnvironment::STATUS_DESTROYING) {
                $this->previews->destroy($existing, 'pr_closed');

                return response('Preview removal queued', 202);
            }

            return response('Ignored', 200);
        }

        if ($event->action !== PullRequestEvent::ACTION_DEPLOY) {
            return response('Ignored', 200);
        }
        if ($event->fromFork) {
            return response('Ignored: pull requests from forks are never deployed', 200);
        }
        if ($event->draft) {
            return response('Ignored: draft', 200);
        }
        if (($reason = $this->previews->unavailableReason($project)) !== null) {
            return response('Ignored: '.$reason, 200);
        }

        try {
            $result = $this->previews->openOrUpdate($project, $event);
        } catch (\RuntimeException $e) {
            return response($e->getMessage(), 422);
        }

        if ($result['status'] === 'limit') {
            // Only say so once, when the request is first opened, not on every push.
            if ($existing === null) {
                $this->commenter->limitReached($project, $event, PlanLimits::forProject($project)->maxPreviews());
            }

            return response('Preview limit reached', 200);
        }

        return response('Preview deploy queued', 202);
    }
}
