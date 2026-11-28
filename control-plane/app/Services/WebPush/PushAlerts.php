<?php

namespace App\Services\WebPush;

use App\Models\Server;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WebPushSubscription;
use App\Services\FirebasePush;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Push notifications for alerts — fired from the same places that post to Slack.
 *
 * Recipients: the alert's user plus every teammate on the server's team who turned on
 * push in this browser/phone. Each person's own settings decide which severities reach them.
 * Browser Web Push (VAPID) works on every deploy; Firebase devices are also served when configured.
 */
class PushAlerts
{
    private const SEVERITY_RANK = ['info' => 1, 'warning' => 2, 'critical' => 3];

    public function __construct(
        private readonly WebPushSender $sender,
        private readonly VapidKeys $vapid,
        private readonly FirebasePush $firebase,
    ) {}

    public function webPushAvailable(): bool
    {
        return $this->vapid->available();
    }

    /**
     * @param  array{title?: string|null, body?: string|null, link?: string|null, severity?: string|null, dedupe_key?: string|null}  $alert
     */
    public function fanOut(User $user, ?Server $server, array $alert): void
    {
        foreach ($this->recipients($user, $server) as $recipient) {
            $this->deliverToUser($recipient, $server, $alert);
        }
    }

    /**
     * @param  array{title?: string|null, body?: string|null, link?: string|null, severity?: string|null, dedupe_key?: string|null}  $alert
     * @return int number of devices the alert was handed to
     */
    public function deliverToUser(User $user, ?Server $server, array $alert, bool $force = false): int
    {
        $severity = $this->normalizeSeverity((string) ($alert['severity'] ?? 'critical'));
        $title = trim((string) ($alert['title'] ?? '')) ?: 'sshship alert';
        $body = trim((string) ($alert['body'] ?? ''));

        if (! $force && ! $this->wants($user, $severity)) {
            return 0;
        }

        $dedupe = (string) ($alert['dedupe_key'] ?? '') ?: Str::slug($title).'-'.($server?->id ?? 'fleet');
        if (! $force && ! Cache::add('push:sent:'.$user->id.':'.md5($severity.'|'.$dedupe), 1, now()->addMinutes(5))) {
            return 0;
        }

        $link = $this->absoluteLink($alert['link'] ?? null, $server);
        $label = match ($severity) {
            'recovery' => '✅ Resolved',
            'critical' => '🔴 Critical',
            'warning' => '🟠 Warning',
            default => 'ℹ️ Info',
        };
        $displayTitle = str_starts_with($title, $label) ? $title : $label.' · '.$title;
        $plainBody = Str::limit(preg_replace('/\s+/', ' ', $body) ?? $body, 240, '…');
        if ($server && ! str_contains($plainBody, $server->name)) {
            $plainBody = trim($server->name.' — '.$plainBody, ' —');
        }

        $sent = 0;
        if ($this->vapid->available()) {
            $payload = [
                'title' => Str::limit($displayTitle, 110, '…'),
                'body' => $plainBody,
                'url' => $link,
                'severity' => $severity,
                'tag' => 'sshship-'.md5($dedupe),
                'renotify' => $severity === 'critical',
                'requireInteraction' => $severity === 'critical',
                'ts' => now()->getTimestampMs(),
            ];
            $urgency = $severity === 'critical' ? 'high' : ($severity === 'recovery' ? 'low' : 'normal');

            foreach (WebPushSubscription::query()->where('user_id', $user->id)->get() as $sub) {
                $result = $this->sender->send($sub, $payload, $urgency, $dedupe);
                if ($result === WebPushSender::RESULT_SENT) {
                    $sent++;
                    $sub->forceFill(['last_success_at' => now(), 'failures' => 0])->save();
                } elseif ($result === WebPushSender::RESULT_GONE || $sub->failures >= 20) {
                    $sub->delete();
                } else {
                    $sub->increment('failures');
                }
            }
        }

        // Firebase devices registered from Observatory (only when this deploy has Firebase set up).
        if ($severity !== 'recovery' && $this->firebase->wantsPush($user)) {
            try {
                $this->firebase->send($user, $displayTitle, $plainBody, $link, $severity, $dedupe);
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('FCM push failed', ['error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    public function wants(User $user, string $severity): bool
    {
        if (! (bool) ($user->alert_channel_push ?? false)) {
            return false;
        }

        if ($severity === 'recovery') {
            return (bool) ($user->alert_push_recoveries ?? true);
        }

        $min = $this->normalizeSeverity((string) ($user->alert_push_min_severity ?? 'critical'));
        if ($min === 'recovery') {
            $min = 'critical';
        }

        return (self::SEVERITY_RANK[$severity] ?? 3) >= (self::SEVERITY_RANK[$min] ?? 3);
    }

    public function normalizeSeverity(string $severity): string
    {
        $s = strtolower(trim($severity));
        if (\in_array($s, ['recovery', 'recovered', 'resolved', 'ok'], true)) {
            return 'recovery';
        }

        return isset(self::SEVERITY_RANK[$s]) ? $s : 'critical';
    }

    /**
     * @return list<User>
     */
    private function recipients(User $user, ?Server $server): array
    {
        $users = [$user->id => $user];

        $teamId = $server?->team_id;
        if ($teamId) {
            $memberIds = TeamMember::query()
                ->where('team_id', $teamId)
                ->whereNotNull('accepted_at')
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->all();
            $ownerId = $server->team?->owner_id;
            if ($ownerId) {
                $memberIds[] = $ownerId;
            }

            $memberIds = array_values(array_diff(array_unique(array_map('intval', $memberIds)), [$user->id]));
            if ($memberIds !== []) {
                User::query()
                    ->whereIn('id', $memberIds)
                    ->where('alert_channel_push', true)
                    ->get()
                    ->each(function (User $u) use (&$users) {
                        $users[$u->id] = $u;
                    });
            }
        }

        return array_values($users);
    }

    private function absoluteLink(?string $link, ?Server $server): string
    {
        $link = trim((string) $link);
        if ($link === '' && $server) {
            $link = route('servers.show', $server);
        }
        if ($link === '') {
            return url('/dashboard');
        }

        return str_starts_with($link, 'http') ? $link : url($link);
    }
}
