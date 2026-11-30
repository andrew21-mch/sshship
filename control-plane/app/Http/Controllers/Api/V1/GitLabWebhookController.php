<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\DeploymentService;
use App\Services\Previews\PreviewWebhookHandler;
use App\Services\Previews\PullRequestEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Handles incoming GitLab Push and Tag Push webhook events.
 *
 * GitLab uses a plain token (not HMAC) sent as X-Gitlab-Token.
 * The token is compared using constant-time hash_equals to prevent timing attacks.
 */
class GitLabWebhookController extends Controller
{
    public function __construct(
        private readonly DeploymentService $deployments,
        private readonly PreviewWebhookHandler $previews,
    ) {}

    public function handle(Request $request, Project $project): Response
    {
        if (! in_array($project->deployment_type, [Project::TYPE_GIT, Project::TYPE_DOCKER], true)) {
            return response('Webhook deploy is only for Git or Docker projects', 404);
        }

        if (! $project->webhook_secret) {
            return response('Webhook not configured', 404);
        }

        // GitLab sends the secret token in X-Gitlab-Token (plain, not HMAC)
        $token = $request->header('X-Gitlab-Token', '');
        if (! hash_equals($project->webhook_secret, $token)) {
            return response('Invalid token', 403);
        }

        $payload = $request->getContent();
        $json    = json_decode($payload, true);
        if (! is_array($json)) {
            return response('Invalid payload', 400);
        }

        $kind = $json['object_kind'] ?? '';
        if ($kind === 'merge_request') {
            return $this->previews->handle($project, PullRequestEvent::fromGitLab($json));
        }

        // Otherwise accept push events only (object_kind = push | tag_push)
        if (! in_array($kind, ['push', 'tag_push'], true)) {
            return response('Ignored', 200);
        }

        $ref    = $json['ref'] ?? '';
        $branch = $project->branch;
        if ($branch === null || $branch === '') {
            return response('Project branch missing', 422);
        }

        $expectedRef = 'refs/heads/'.$branch;
        if ($ref !== $expectedRef) {
            return response('Ignored', 200);
        }

        // Skip if nothing changed (e.g. deleted branch push)
        $after = $json['after'] ?? '';
        if ($after === '0000000000000000000000000000000000000000') {
            return response('Ignored', 200);
        }

        try {
            $this->deployments->queueDeployFromWebhook($project, 'gitlab');
        } catch (\RuntimeException $e) {
            return response($e->getMessage(), 422);
        }

        return response('Accepted', 202);
    }
}
