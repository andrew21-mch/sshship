<?php

namespace App\Services\Messaging;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Telegram bot alerts (free, popular with African developers).
 *
 * Linking: user clicks "Connect Telegram" → t.me/<bot>?start=<token> → Telegram sends "/start <token>"
 * to our webhook → we store the chat id. No copy-pasting chat ids.
 */
class TelegramBot
{
    private const LINK_TTL_MINUTES = 15;

    public function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token')) && filled(config('services.telegram.bot_username'));
    }

    public function connectUrl(User $user): ?string
    {
        if (! $this->isConfigured()) {
            return null;
        }
        $token = Str::random(32); // Telegram start param: [A-Za-z0-9_-], ≤ 64 chars
        Cache::put($this->linkKey($token), $user->id, now()->addMinutes(self::LINK_TTL_MINUTES));

        return 'https://t.me/'.ltrim((string) config('services.telegram.bot_username'), '@').'?start='.$token;
    }

    /**
     * Handle an incoming bot update. Returns a short status for logs/tests.
     *
     * @param  array<string,mixed>  $update
     */
    public function handleUpdate(array $update): string
    {
        $chatId = data_get($update, 'message.chat.id');
        $text = trim((string) data_get($update, 'message.text', ''));
        if ($chatId === null || $text === '') {
            return 'ignored';
        }
        $chatId = (string) $chatId;

        if (preg_match('/^\/start(?:@\w+)?\s+([A-Za-z0-9_-]{16,64})$/', $text, $m)) {
            $userId = Cache::pull($this->linkKey($m[1]));
            $user = $userId ? User::query()->find($userId) : null;
            if (! $user) {
                $this->send($chatId, 'This link has expired. Open sshship → Monitoring settings and tap "Connect Telegram" again.');

                return 'expired';
            }
            $user->forceFill(['telegram_chat_id' => $chatId, 'alert_channel_telegram' => true])->save();
            $this->send($chatId, "✅ Connected to sshship as {$user->email}. You'll get server alerts and billing reminders here. Send /stop to disconnect.");

            return 'linked';
        }

        if (preg_match('/^\/stop(?:@\w+)?$/', $text)) {
            $n = User::query()->where('telegram_chat_id', $chatId)
                ->update(['telegram_chat_id' => null, 'alert_channel_telegram' => false]);
            $this->send($chatId, $n > 0 ? 'Disconnected. You will no longer get sshship messages here.' : 'This chat is not connected to sshship.');

            return 'unlinked';
        }

        $this->send($chatId, 'Hi! To connect this chat, open sshship → Monitoring settings and tap "Connect Telegram".');

        return 'help';
    }

    public function send(string $chatId, string $text): bool
    {
        if (! filled(config('services.telegram.bot_token')) || $chatId === '') {
            return false;
        }

        try {
            $res = Http::timeout(8)->asJson()->post($this->api('sendMessage'), [
                'chat_id' => $chatId,
                'text' => Str::limit($text, 4000, '…'),
                'disable_web_page_preview' => true,
            ]);
            if (! $res->successful()) {
                Log::warning('Telegram send failed', ['status' => $res->status(), 'error' => data_get($res->json(), 'description')]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Telegram send failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    public function sendToUser(User $user, string $text): bool
    {
        return filled($user->telegram_chat_id) && $this->send((string) $user->telegram_chat_id, $text);
    }

    /** Register our webhook with Telegram (run once after setting TELEGRAM_* env). */
    public function setWebhook(string $url): array
    {
        $res = Http::timeout(10)->asJson()->post($this->api('setWebhook'), array_filter([
            'url' => $url,
            'secret_token' => config('services.telegram.webhook_secret'),
            'allowed_updates' => ['message'],
        ]));

        return $res->json() ?? ['ok' => false, 'description' => 'HTTP '.$res->status()];
    }

    private function api(string $method): string
    {
        return 'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$method;
    }

    private function linkKey(string $token): string
    {
        return 'telegram:link:'.hash('sha256', $token);
    }
}
