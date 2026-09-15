<?php

namespace App\Services;

use App\Mail\DatabaseBackupNotificationMail;
use App\Mail\DeploymentNotificationMail;
use App\Models\DatabaseBackup;
use App\Models\Deployment;
use App\Models\Project;
use App\Rules\WebhookUrl;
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

    public function notifyDatabaseBackup(DatabaseBackup $backup): void
    {
        $backup->loadMissing('project.user', 'project.server', 'server.user');
        $success = $backup->last_status === 'success';

        if ($success && ! $backup->notify_on_success) {
            return;
        }
        if (! $success && ! $backup->notify_on_failure) {
            return;
        }

        $owner = $backup->owner();
        $emails = array_filter([
            $backup->notify_email,
            $backup->project?->notify_email,
            $owner?->alertEmail(),
        ]);

        if ($emails === []) {
            return;
        }

        try {
            foreach (array_unique($emails) as $email) {
                $name = ($owner && $owner->alertEmail() === $email) ? $owner->name : null;
                Mail::to($email)->send(new DatabaseBackupNotificationMail($backup, $success, $name));
            }
        } catch (\Throwable $e) {
            Log::warning("Notification email failed for database backup #{$backup->id}: {$e->getMessage()}");
        }
    }

    private function sendEmail(Project $project, Deployment $deployment, bool $success): void
    {
        $emails = array_filter([
            $project->notify_email,
            $project->user?->alertEmail(),
        ]);

        if (empty($emails)) {
            return;
        }

        try {
            foreach (array_unique($emails) as $email) {
                $name = ($project->user?->alertEmail() && $email === $project->user?->alertEmail()) ? $project->user?->name : null;
                Mail::to($email)->send(new DeploymentNotificationMail($project, $deployment, $success, $name));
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
        if (! WebhookUrl::isAllowed((string) $project->notify_slack_url, 'slack')) {
            Log::warning("Blocked unsafe Slack webhook URL for project #{$project->id}.");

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
                'footer' => 'sshship',
                'ts'     => time(),
            ]],
        ];

        try {
            Http::timeout(5)
                ->withOptions(['allow_redirects' => false])
                ->post($project->notify_slack_url, $payload);
        } catch (\Throwable $e) {
            Log::warning("Slack notification failed for deployment #{$deployment->id}: {$e->getMessage()}");
        }
    }

    private function sendDiscord(Project $project, Deployment $deployment, bool $success): void
    {
        if (empty($project->notify_discord_url)) {
            return;
        }
        if (! WebhookUrl::isAllowed((string) $project->notify_discord_url, 'discord')) {
            Log::warning("Blocked unsafe Discord webhook URL for project #{$project->id}.");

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
                'footer'      => ['text' => 'sshship'],
                'timestamp'   => now()->toIso8601String(),
            ]],
        ];

        try {
            Http::timeout(5)
                ->withOptions(['allow_redirects' => false])
                ->post($project->notify_discord_url, $payload);
        } catch (\Throwable $e) {
            Log::warning("Discord notification failed for deployment #{$deployment->id}: {$e->getMessage()}");
        }
    }

    // Note: deployment emails are now sent via a styled Mailable (HTML + text).
}
