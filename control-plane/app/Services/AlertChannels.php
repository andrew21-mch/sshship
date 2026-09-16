<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use App\Rules\WebhookUrl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Alert delivery for email / Slack / Discord.
 * Account defaults on Monitoring; a server group may override with its own channels.
 */
class AlertChannels
{
    public function groupFor(?Server $server): ?ServerGroup
    {
        if (! $server) {
            return null;
        }

        if ($server->relationLoaded('group')) {
            return $server->group;
        }

        if (! $server->server_group_id) {
            return null;
        }

        return $server->group()->first();
    }

    public function usesGroupOverride(?Server $server): bool
    {
        $group = $this->groupFor($server);

        return $group !== null && (bool) $group->alerts_override;
    }

    public function wantsEmail(User $user, ?Server $server = null): bool
    {
        if ($this->usesGroupOverride($server)) {
            $group = $this->groupFor($server);

            return $group !== null
                && (bool) $group->alert_channel_email
                && filled($this->alertEmail($user, $server));
        }

        return (bool) ($user->alert_channel_email ?? true)
            && (bool) ($user->infra_email_enabled ?? true)
            && filled($this->alertEmail($user, $server));
    }

    public function wantsSlack(User $user, ?Server $server = null): bool
    {
        if ($this->usesGroupOverride($server)) {
            $group = $this->groupFor($server);

            return $group !== null
                && (bool) $group->alert_channel_slack
                && filled($this->slackWebhook($user, $server));
        }

        return (bool) ($user->alert_channel_slack ?? false)
            && filled($this->slackWebhook($user, $server));
    }

    public function wantsDiscord(User $user, ?Server $server = null): bool
    {
        if ($this->usesGroupOverride($server)) {
            $group = $this->groupFor($server);

            return $group !== null
                && (bool) $group->alert_channel_discord
                && filled($this->discordWebhook($user, $server));
        }

        return (bool) ($user->alert_channel_discord ?? false)
            && filled($this->discordWebhook($user, $server));
    }

    public function alertEmail(User $user, ?Server $server = null): ?string
    {
        if ($this->usesGroupOverride($server)) {
            $group = $this->groupFor($server);
            $groupEmail = $group?->alertEmailOrNull();
            if ($groupEmail) {
                return $groupEmail;
            }
        }

        return $user->alertEmail();
    }

    public function slackWebhook(User $user, ?Server $server = null): ?string
    {
        if ($this->usesGroupOverride($server)) {
            $group = $this->groupFor($server);
            $groupUrl = trim((string) ($group?->alert_slack_webhook ?? ''));
            if ($groupUrl !== '' && WebhookUrl::isAllowed($groupUrl, 'slack')) {
                return $groupUrl;
            }

            return null;
        }

        $account = trim((string) ($user->alert_slack_webhook ?? ''));
        if ($account !== '' && WebhookUrl::isAllowed($account, 'slack')) {
            return $account;
        }

        if ($server) {
            $projectUrl = $server->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
            if (is_string($projectUrl) && $projectUrl !== '' && WebhookUrl::isAllowed($projectUrl, 'slack')) {
                return $projectUrl;
            }
        }

        return null;
    }

    public function discordWebhook(User $user, ?Server $server = null): ?string
    {
        if ($this->usesGroupOverride($server)) {
            $group = $this->groupFor($server);
            $groupUrl = trim((string) ($group?->alert_discord_webhook ?? ''));
            if ($groupUrl !== '' && WebhookUrl::isAllowed($groupUrl, 'discord')) {
                return $groupUrl;
            }

            return null;
        }

        $account = trim((string) ($user->alert_discord_webhook ?? ''));
        if ($account !== '' && WebhookUrl::isAllowed($account, 'discord')) {
            return $account;
        }

        if ($server) {
            $projectUrl = $server->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');
            if (is_string($projectUrl) && $projectUrl !== '' && WebhookUrl::isAllowed($projectUrl, 'discord')) {
                return $projectUrl;
            }
        }

        return null;
    }

    public function notifyChat(User $user, string $text, ?Server $server = null, ?string $context = null): void
    {
        if ($this->wantsSlack($user, $server)) {
            $url = $this->slackWebhook($user, $server);
            if ($url) {
                $this->postSlack($url, $text, $context);
            }
        }

        if ($this->wantsDiscord($user, $server)) {
            $url = $this->discordWebhook($user, $server);
            if ($url) {
                $this->postDiscord($url, $text, $context);
            }
        }
    }

    public function postSlack(string $url, string $text, ?string $context = null): void
    {
        try {
            Http::timeout(5)->post($url, ['text' => $text]);
        } catch (\Throwable $e) {
            Log::warning('Slack alert failed', [
                'context' => $context,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function postDiscord(string $url, string $content, ?string $context = null): void
    {
        try {
            Http::timeout(5)->post($url, ['content' => $content]);
        } catch (\Throwable $e) {
            Log::warning('Discord alert failed', [
                'context' => $context,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
