<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\DeploymentService;
use App\Services\Previews\PreviewWebhookHandler;
use App\Services\Previews\PullRequestEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GitHubWebhookController extends Controller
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

        $signature = $request->header('X-Hub-Signature-256', '');
        $payload = $request->getContent();
        $expected = 'sha256='.hash_hmac('sha256', $payload, $project->webhook_secret);

        if (! hash_equals($expected, $signature)) {
            return response('Invalid signature', 403);
        }

        $json = json_decode($payload, true);
        if (! is_array($json)) {
            return response('Invalid payload', 400);
        }

        $event = (string) $request->header('X-GitHub-Event', 'push');
        if ($event === 'ping') {
            return response('pong', 200);
        }
        if ($event === 'pull_request') {
            return $this->previews->handle($project, PullRequestEvent::fromGitHub($json));
        }
        if ($event !== 'push') {
            return response('Ignored', 200);
        }

        $ref = $json['ref'] ?? '';
        $branch = $project->branch;
        if ($branch === null || $branch === '') {
            return response('Project branch missing', 422);
        }

        $expectedRef = 'refs/heads/'.$branch;
        if ($ref !== $expectedRef) {
            return response('Ignored', 200);
        }

        try {
            $this->deployments->queueDeployFromWebhook($project, 'github');
        } catch (\RuntimeException $e) {
            return response($e->getMessage(), 422);
        }

        return response('Accepted', 202);
    }
}
