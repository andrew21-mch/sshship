<?php

namespace App\Services;

use App\Models\Server;
use App\Models\User;
use App\Rules\WebhookUrl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Account-wide alert delivery (email / Slack / Discord).
 * One setup on Monitoring covers every server — no per-server hopping.
 */
class AlertChannels
{
    public function wantsEmail(User $user): bool
    {
        return (bool) ($user->alert_channel_email ?? true)
            && (bool) ($user->infra_email_enabled ?? true)
            && filled($user->alertEmail());
    }

    public function wantsSlack(User $user, ?Server $server = null): bool
    {
        return (bool) ($user->alert_channel_slack ?? false)
            && filled($this->slackWebhook($user, $server));
    }

    public function wantsDiscord(User $user, ?Server $server = null): bool
    {
        return (bool) ($user->alert_channel_discord ?? false)
            && filled($this->discordWebhook($user, $server));
    }

    public function slackWebhook(User $user, ?Server $server = null): ?string
    {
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
