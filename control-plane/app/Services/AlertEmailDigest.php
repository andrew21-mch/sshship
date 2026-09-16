<?php

namespace App\Services;

use App\Mail\InfraDigestMail;
use App\Mail\SimpleAlertMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Batches alert emails per account (all servers → one summary).
 * Only truly urgent events (unreachable, uptime/health down) send immediately.
 */
class AlertEmailDigest
{
    /** @var array<int, array{email: string, items: list<array{server: string, kind: string, lines: list<string>}>}> */
    private array $pending = [];

    /**
     * @param  list<string>  $lines
     */
    public function queue(int $userId, string $email, string $serverName, string $kind, array $lines): void
    {
        $email = trim($email);
        $lines = array_values(array_filter(array_map(
            static fn ($l) => trim((string) $l),
            $lines
        ), static fn ($l) => $l !== ''));

        if ($userId < 1 || $email === '' || $lines === []) {
            return;
        }

        if (! isset($this->pending[$userId])) {
            $this->pending[$userId] = [
                'email' => $email,
                'items' => [],
            ];
        } else {
            $this->pending[$userId]['email'] = $email;
        }

        $this->pending[$userId]['items'][] = [
            'server' => $serverName,
            'kind' => $kind,
            'lines' => $lines,
        ];
    }

    public function sendCritical(
        User $user,
        string $subjectLine,
        string $title,
        string $body,
        ?string $link = null,
    ): void {
        if (! app(AlertChannels::class)->wantsEmail($user)) {
            return;
        }

        $to = $user->alertEmail();
        if (! $to) {
            return;
        }

        try {
            Mail::to($to)->send(new SimpleAlertMail(
                subjectLine: $subjectLine,
                title: $title,
                body: $body,
                link: $link,
                recipientName: $user->name ?? null,
            ));
        } catch (\Throwable $e) {
            Log::warning('Critical alert email failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function flush(): void
    {
        $userIds = array_unique(array_merge(
            array_keys($this->pending),
            $this->cachedUserIds()
        ));

        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            $merged = $this->mergePendingForUser($userId);
            if ($merged === null) {
                continue;
            }

            $user = User::query()->find($userId);
            if (! $user) {
                $this->clearUserPending($userId);
                continue;
            }
            if (! app(AlertChannels::class)->wantsEmail($user)) {
                $this->clearUserPending($userId);
                continue;
            }

            $email = $user->alertEmail() ?: (string) ($merged['email'] ?? '');
            $items = $merged['items'] ?? [];
            if ($email === '' || $items === []) {
                $this->clearUserPending($userId);
                continue;
            }

            $minMinutes = max(1, min(1440, (int) ($user->infra_email_digest_minutes ?? 30)));
            $throttleKey = "alert:digest:last_sent:user:{$userId}";
            $last = Cache::get($throttleKey);
            if (is_string($last) && $last !== '') {
                try {
                    if (Carbon::parse($last)->diffInMinutes(now()) < $minMinutes) {
                        // Keep pending for the next flush window.
                        $this->writeCachePending($userId, $email, $items);
                        unset($this->pending[$userId]);
                        continue;
                    }
                } catch (\Throwable) {
                    // ignore parse failures
                }
            }

            try {
                Mail::to($email)->send(new InfraDigestMail(
                    now()->toDateTimeString(),
                    $this->collapseItems($items),
                    $user->name ?? null,
                ));
                Cache::forever($throttleKey, now()->toIso8601String());
                $this->clearUserPending($userId);
            } catch (\Throwable $e) {
                Log::warning('Alert digest email failed', [
                    'user_id' => $userId,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
                $this->writeCachePending($userId, $email, $items);
            }
        }

        $this->pending = [];
    }

    /**
     * @param  list<array{server: string, kind: string, lines: list<string>}>  $items
     * @return list<array{server: string, kind: string, lines: list<string>}>
     */
    private function collapseItems(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $server = (string) ($item['server'] ?? 'Server');
            $kind = (string) ($item['kind'] ?? 'alert');
            $key = $server."\0".$kind;
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'server' => $server,
                    'kind' => $kind,
                    'lines' => [],
                ];
            }
            foreach (($item['lines'] ?? []) as $line) {
                $line = trim((string) $line);
                if ($line === '') {
                    continue;
                }
                if (! in_array($line, $grouped[$key]['lines'], true)) {
                    $grouped[$key]['lines'][] = $line;
                }
            }
        }

        return array_values($grouped);
    }

    /**
     * @return array{email: string, items: list<array{server: string, kind: string, lines: list<string>}>}|null
     */
    private function mergePendingForUser(int $userId): ?array
    {
        $cached = Cache::get($this->cacheKey($userId));
        $memory = $this->pending[$userId] ?? null;

        $email = '';
        $items = [];

        if (is_array($cached)) {
            $email = (string) ($cached['email'] ?? '');
            $items = is_array($cached['items'] ?? null) ? $cached['items'] : [];
        }
        if (is_array($memory)) {
            $email = (string) ($memory['email'] ?? $email);
            foreach ($memory['items'] ?? [] as $item) {
                $items[] = $item;
            }
        }

        if ($email === '' || $items === []) {
            return null;
        }

        return ['email' => $email, 'items' => $items];
    }

    /**
     * @param  list<array{server: string, kind: string, lines: list<string>}>  $items
     */
    private function writeCachePending(int $userId, string $email, array $items): void
    {
        Cache::put($this->cacheKey($userId), [
            'email' => $email,
            'items' => $items,
        ], now()->addHours(6));

        $index = Cache::get($this->indexKey(), []);
        if (! is_array($index)) {
            $index = [];
        }
        if (! in_array($userId, $index, true)) {
            $index[] = $userId;
            Cache::put($this->indexKey(), $index, now()->addHours(6));
        }
    }

    private function clearUserPending(int $userId): void
    {
        unset($this->pending[$userId]);
        Cache::forget($this->cacheKey($userId));
        $index = Cache::get($this->indexKey(), []);
        if (is_array($index)) {
            $index = array_values(array_filter($index, static fn ($id) => (int) $id !== $userId));
            Cache::put($this->indexKey(), $index, now()->addHours(6));
        }
    }

    /** @return list<int> */
    private function cachedUserIds(): array
    {
        $index = Cache::get($this->indexKey(), []);
        if (! is_array($index)) {
            return [];
        }

        return array_map('intval', $index);
    }

    private function cacheKey(int $userId): string
    {
        return "alert:digest:pending:user:{$userId}";
    }

    private function indexKey(): string
    {
        return 'alert:digest:pending:index';
    }
}
