<?php

namespace App\Services;

use App\Models\Deployment;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public function notifyDeployment(Deployment $deployment): void
    {
        $deployment->loadMissing('project');
        $project = $deployment->project;
        $success = $deployment->status === Deployment::STATUS_SUCCESS;

        if ($success && ! $project->notify_on_success) {
            return;
        }
        if (! $success && ! $project->notify_on_failure) {
            return;
        }

        $this->sendEmail($project, $deployment, $success);
        $this->sendSlack($project, $deployment, $success);
        $this->sendDiscord($project, $deployment, $success);
    }

    private function sendEmail(Project $project, Deployment $deployment, bool $success): void
    {
        $emails = array_filter([
            $project->notify_email,
            $project->user?->email,
        ]);

        if (empty($emails)) {
            return;
        }

        $subject = $success
            ? "✅ [{$project->name}] Deployment #{$deployment->id} succeeded"
            : "❌ [{$project->name}] Deployment #{$deployment->id} failed";

        $body = $this->buildEmailBody($project, $deployment, $success);

        try {
            foreach (array_unique($emails) as $email) {
                Mail::raw($body, function ($msg) use ($email, $subject): void {
                    $msg->to($email)->subject($subject);
                });
            }
        } catch (\Throwable $e) {
            Log::warning("Notification email failed for deployment #{$deployment->id}: {$e->getMessage()}");
        }
    }

    private function sendSlack(Project $project, Deployment $deployment, bool $success): void
    {
        if (empty($project->notify_slack_url)) {
            return;
        }

        $color   = $success ? '#22c55e' : '#ef4444';
        $status  = $success ? '✅ Success' : '❌ Failed';
        $url     = url("/projects/{$project->id}/deployments/{$deployment->id}");
        $sha     = $deployment->deployed_sha ? substr($deployment->deployed_sha, 0, 7) : 'n/a';
        $dur     = $deployment->duration() ?? 'n/a';

        $payload = [
            'attachments' => [[
                'color'  => $color,
                'title'  => "{$status} — {$project->name} #{$deployment->id}",
                'title_link' => $url,
                'fields' => [
                    ['title' => 'Status',   'value' => $deployment->status, 'short' => true],
                    ['title' => 'SHA',      'value' => $sha,                'short' => true],
                    ['title' => 'Duration', 'value' => $dur,                'short' => true],
                    ['title' => 'Server',   'value' => $project->server?->name ?? '—', 'short' => true],
                ],
                'footer' => 'StackPilot',
                'ts'     => time(),
            ]],
        ];

        try {
            Http::timeout(5)->post($project->notify_slack_url, $payload);
        } catch (\Throwable $e) {
            Log::warning("Slack notification failed for deployment #{$deployment->id}: {$e->getMessage()}");
        }
    }

    private function sendDiscord(Project $project, Deployment $deployment, bool $success): void
    {
        if (empty($project->notify_discord_url)) {
            return;
        }

        $color   = $success ? 0x22c55e : 0xef4444;
        $status  = $success ? '✅ Deployment succeeded' : '❌ Deployment failed';
        $sha     = $deployment->deployed_sha ? substr($deployment->deployed_sha, 0, 7) : 'n/a';
        $dur     = $deployment->duration() ?? 'n/a';
        $url     = url("/projects/{$project->id}/deployments/{$deployment->id}");

        $payload = [
            'embeds' => [[
                'title'       => "{$status} — {$project->name}",
                'url'         => $url,
                'color'       => $color,
                'description' => "Deployment **#{$deployment->id}** | SHA `{$sha}` | Duration `{$dur}`",
                'fields'      => [
                    ['name' => 'Project', 'value' => $project->name,                   'inline' => true],
                    ['name' => 'Server',  'value' => $project->server?->name ?? '—',   'inline' => true],
                    ['name' => 'Status',  'value' => ucfirst($deployment->status),      'inline' => true],
                ],
                'footer'      => ['text' => 'StackPilot'],
                'timestamp'   => now()->toIso8601String(),
            ]],
        ];

        try {
            Http::timeout(5)->post($project->notify_discord_url, $payload);
        } catch (\Throwable $e) {
            Log::warning("Discord notification failed for deployment #{$deployment->id}: {$e->getMessage()}");
        }
    }

    private function buildEmailBody(Project $project, Deployment $deployment, bool $success): string
    {
        $status = $success ? 'SUCCEEDED' : 'FAILED';
        $sha    = $deployment->deployed_sha ? substr($deployment->deployed_sha, 0, 7) : 'n/a';
        $dur    = $deployment->duration() ?? 'n/a';
        $url    = url("/projects/{$project->id}/deployments/{$deployment->id}");

        return implode("\n", [
            "Deployment #{$deployment->id} {$status}",
            "",
            "Project : {$project->name}",
            "Server  : ".($project->server?->name ?? '—'),
            "SHA     : {$sha}",
            "Duration: {$dur}",
            $deployment->error_message ? "Error   : {$deployment->error_message}" : '',
            "",
            "View logs: {$url}",
        ]);
    }
}
