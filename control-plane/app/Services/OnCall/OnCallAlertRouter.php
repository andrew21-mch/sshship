<?php

namespace App\Services\OnCall;

use App\Models\InAppNotification;
use App\Models\OnCallEscalation;
use App\Models\Server;
use App\Models\TeamOnCallSetting;
use App\Models\User;
use App\Services\AlertChannels;
use App\Services\AlertEmailDigest;
use App\Services\AlertQuieting;
use App\Services\CriticalOutbound;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Route critical monitoring alerts through team on-call (primary → backup escalate).
 * Personal / disabled on-call falls back to the resource owner.
 */
final class OnCallAlertRouter
{
    public function __construct(
        private readonly OnCallResolver $resolver,
        private readonly AlertChannels $channels,
        private readonly CriticalOutbound $critical,
        private readonly AlertQuieting $quieting,
    ) {}

    public function deliverCritical(
        ?int $teamId,
        User $owner,
        string $sourceType,
        int $sourceId,
        string $title,
        string $plain,
        ?string $link,
        string $emailSubject,
        string $chatText,
        string $chatContext,
        ?Server $server,
        AlertEmailDigest $digest,
        string $inAppType = 'critical',
        string $severity = CriticalOutbound::SEVERITY_CRITICAL,
    ): void {
        if (! $this->quieting->shouldNotify($teamId, $owner, $sourceType, $sourceId, $title)) {
            return;
        }

        $setting = $this->resolver->settingForTeam($teamId);
        $assignee = $this->resolver->primary($teamId, $owner);
        $allowed = $setting ? $setting->channels() : ['email', 'slack', 'discord', 'pagerduty', 'opsgenie', 'webhook', 'sms', 'whatsapp', 'telegram', 'push'];

        $this->notifyAssignee(
            $assignee,
            $owner,
            $allowed,
            $inAppType,
            $title,
            $plain,
            $link,
            $emailSubject,
            $chatText,
            $chatContext,
            $server,
            $digest,
            criticalEmail: true,
            severity: $severity,
            sourceType: $sourceType,
            sourceId: $sourceId,
        );

        if ($setting && $teamId) {
            $this->openEscalation($setting, $teamId, $sourceType, $sourceId, $title, $plain, $link, $chatContext, $server, $assignee);
        }
    }

    public function deliverRecovery(
        ?int $teamId,
        User $owner,
        string $sourceType,
        int $sourceId,
        string $title,
        string $plain,
        ?string $link,
        string $emailSubject,
        string $chatText,
        string $chatContext,
        ?Server $server,
        AlertEmailDigest $digest,
        string $serverLabel,
        string $digestKind,
    ): void {
        $this->quieting->resolveGroup($teamId, $owner, $sourceType, $sourceId, $title);

        $setting = $this->resolver->settingForTeam($teamId);
        $allowed = $setting ? $setting->channels() : ['email', 'slack', 'discord', 'pagerduty', 'opsgenie', 'webhook', 'sms', 'whatsapp', 'telegram', 'push'];

        $open = $this->findOpen($teamId, $sourceType, $sourceId);
        $recipients = [];

        if ($open) {
            $primary = $open->primaryUser ?: User::query()->find($open->primary_user_id);
            if ($primary) {
                $recipients[$primary->id] = $primary;
            }
            if ($open->backup_notified_at && $open->backup_user_id) {
                $backup = $open->backupUser ?: User::query()->find($open->backup_user_id);
                if ($backup) {
                    $recipients[$backup->id] = $backup;
                }
            }
            $allowed = $open->channels();
            $open->forceFill(['resolved_at' => now()])->save();
        }

        if ($recipients === []) {
            $recipients[$owner->id] = $this->resolver->primary($teamId, $owner);
        }

        foreach ($recipients as $user) {
            $this->notifyAssignee(
                $user,
                $owner,
                $allowed,
                'alert',
                $title,
                $plain,
                $link,
                $emailSubject,
                $chatText,
                $chatContext,
                $server,
                $digest,
                criticalEmail: false,
                digestKind: $digestKind,
                serverLabel: $serverLabel,
                severity: CriticalOutbound::SEVERITY_INFO,
                sourceType: $sourceType,
                sourceId: $sourceId,
                resolveCritical: true,
            );
        }
    }

    /** Resolve open escalation without sending recovery mail (e.g. metrics back). */
    public function resolveQuietly(?int $teamId, string $sourceType, int $sourceId): void
    {
        $open = $this->findOpen($teamId, $sourceType, $sourceId);
        if ($open) {
            $open->forceFill(['resolved_at' => now()])->save();
        }
    }

    public function acknowledge(OnCallEscalation $escalation, User $actor): OnCallEscalation
    {
        if ($escalation->resolved_at) {
            return $escalation;
        }

        $escalation->forceFill([
            'acknowledged_at' => $escalation->acknowledged_at ?? now(),
            'acknowledged_by_user_id' => $actor->id,
        ])->save();

        return $escalation->fresh();
    }

    public function escalateDue(AlertEmailDigest $digest): int
    {
        $count = 0;
        $due = OnCallEscalation::query()
            ->whereNull('resolved_at')
            ->whereNull('acknowledged_at')
            ->whereNull('backup_notified_at')
            ->whereNotNull('backup_user_id')
            ->whereNotNull('primary_notified_at')
            ->orderBy('id')
            ->limit(100)
            ->get();

        foreach ($due as $row) {
            if (! $row->dueForBackupEscalation()) {
                continue;
            }

            $backup = $row->backupUser ?: User::query()->find($row->backup_user_id);
            if (! $backup) {
                $row->forceFill(['backup_notified_at' => now()])->save();

                continue;
            }

            $server = $row->server_id ? Server::query()->find($row->server_id) : null;
            $title = 'No one acknowledged: '.$row->title;
            $plain = "This alert was still open after {$row->escalation_minutes} minutes, so it was sent to the backup on-call person.\n\n"
                .trim((string) $row->body);
            $chat = "{$title}\n{$plain}";

            $this->notifyAssignee(
                $backup,
                $backup,
                $row->channels(),
                'critical',
                $title,
                $plain,
                $row->link,
                '🚨 '.$title,
                $chat,
                ($row->chat_context ?: 'oncall.escalate').'.backup',
                $server,
                $digest,
                criticalEmail: true,
                severity: CriticalOutbound::SEVERITY_CRITICAL,
                sourceType: $row->source_type,
                sourceId: (int) $row->source_id,
            );

            $row->forceFill(['backup_notified_at' => now()])->save();
            $count++;
        }

        return $count;
    }

    /**
     * @param  list<string>  $allowedChannels
     */
    private function notifyAssignee(
        User $assignee,
        User $owner,
        array $allowedChannels,
        string $inAppType,
        string $title,
        string $plain,
        ?string $link,
        string $emailSubject,
        string $chatText,
        string $chatContext,
        ?Server $server,
        AlertEmailDigest $digest,
        bool $criticalEmail,
        string $digestKind = 'alert',
        string $serverLabel = 'Server',
        string $severity = CriticalOutbound::SEVERITY_CRITICAL,
        ?string $sourceType = null,
        ?int $sourceId = null,
        bool $resolveCritical = false,
    ): void {
        InAppNotification::notify($assignee->id, $inAppType, $title, $plain, $link);
        if ($owner->id !== $assignee->id) {
            InAppNotification::notify($owner->id, $inAppType, $title, $plain, $link);
        }

        $allowEmail = in_array('email', $allowedChannels, true);
        $allowSlack = in_array('slack', $allowedChannels, true);
        $allowDiscord = in_array('discord', $allowedChannels, true);

        if ($allowEmail && $this->channels->wantsEmail($assignee, $server)) {
            if ($criticalEmail) {
                $digest->sendCritical($assignee, $emailSubject, $title, $plain, $link, $server);
            } else {
                $to = $this->channels->alertEmail($assignee, $server);
                if ($to) {
                    $digest->queue($assignee->id, $to, $serverLabel, $digestKind, [$plain]);
                }
            }
        }

        $this->notifyChatFiltered(
            $assignee,
            $server,
            $chatText,
            $chatContext,
            $allowSlack,
            $allowDiscord,
            [
                'title' => $title,
                'body' => $plain,
                'link' => $link,
                'severity' => $severity,
            ],
        );

        $dedupe = ($sourceType ?? 'alert').':'.($sourceId ?? 0).':'.($server?->id ?? 0);

        if (in_array('push', $allowedChannels, true)) {
            $this->channels->pushToSubscribers($assignee, $server, $chatText, $chatContext, [
                'title' => $title,
                'body' => $plain,
                'link' => $link,
                'severity' => $resolveCritical ? 'recovery' : $severity,
                'dedupe_key' => $dedupe,
            ]);
        }

        $meta = [
            'dedupe_key' => $dedupe,
            'link' => $link,
            'severity' => $severity,
            'source' => 'stackpilot',
            'component' => $server?->name ?? ($sourceType ?? 'monitoring'),
        ];

        if ($resolveCritical) {
            $this->critical->resolve($assignee, $title, $plain, $server, $meta, $allowedChannels);
        } elseif ($criticalEmail) {
            $this->critical->trigger($assignee, $title, $plain, $server, $meta, $allowedChannels);
        }
    }

    /**
     * @param  array{
     *     title?: string|null,
     *     body?: string|null,
     *     link?: string|null,
     *     severity?: string|null,
     * }  $meta
     */
    private function notifyChatFiltered(
        User $user,
        ?Server $server,
        string $text,
        string $context,
        bool $allowSlack,
        bool $allowDiscord,
        array $meta = [],
    ): void {
        if ($allowSlack && $this->channels->wantsSlack($user, $server)) {
            $url = $this->channels->slackWebhook($user, $server);
            if ($url && $this->claimChatDelivery($url, $context)) {
                $this->channels->postSlack($url, $text, $context, array_merge([
                    'server' => $server?->name,
                    'host' => $server?->host,
                ], $meta));
            }
        }

        if ($allowDiscord && $this->channels->wantsDiscord($user, $server)) {
            $url = $this->channels->discordWebhook($user, $server);
            if ($url && $this->claimChatDelivery($url, $context)) {
                $this->channels->postDiscord($url, $text, $context);
            }
        }
    }

    private function claimChatDelivery(string $url, string $context): bool
    {
        $key = 'oncall:chat:'.md5($url.'|'.$context);

        return Cache::add($key, 1, now()->addMinutes(3));
    }

    private function openEscalation(
        TeamOnCallSetting $setting,
        int $teamId,
        string $sourceType,
        int $sourceId,
        string $title,
        string $plain,
        ?string $link,
        string $chatContext,
        ?Server $server,
        User $primary,
    ): void {
        $existing = $this->findOpen($teamId, $sourceType, $sourceId);
        if ($existing) {
            $existing->forceFill([
                'title' => $title,
                'body' => $plain,
                'link' => $link,
                'chat_context' => $chatContext,
                'primary_notified_at' => $existing->primary_notified_at ?? now(),
            ])->save();

            return;
        }

        $backup = $this->resolver->backup($teamId);

        try {
            OnCallEscalation::query()->create([
                'team_id' => $teamId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'server_id' => $server?->id,
                'primary_user_id' => $primary->id,
                'backup_user_id' => $backup?->id ?? $setting->backup_user_id,
                'escalation_minutes' => max(5, (int) $setting->escalation_minutes),
                'notify_channels' => $setting->channels(),
                'title' => $title,
                'body' => $plain,
                'link' => $link,
                'chat_context' => $chatContext,
                'primary_notified_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to open on-call escalation', [
                'team_id' => $teamId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function findOpen(?int $teamId, string $sourceType, int $sourceId): ?OnCallEscalation
    {
        if (! $teamId) {
            return null;
        }

        return OnCallEscalation::query()
            ->where('team_id', $teamId)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->whereNull('resolved_at')
            ->latest('id')
            ->first();
    }
}
