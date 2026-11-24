<?php

namespace App\Console\Commands;

use App\Services\Messaging\TelegramBot;
use Illuminate\Console\Command;

class TelegramSetWebhook extends Command
{
    protected $signature = 'telegram:set-webhook {--url= : Override (default: APP_URL/webhooks/telegram)}';
    protected $description = 'Register the Telegram bot webhook (run once after setting TELEGRAM_* env vars).';

    public function handle(TelegramBot $bot): int
    {
        if (! filled(config('services.telegram.bot_token')) || ! filled(config('services.telegram.webhook_secret'))) {
            $this->error('Set TELEGRAM_BOT_TOKEN and TELEGRAM_WEBHOOK_SECRET first.');

            return self::FAILURE;
        }
        $url = (string) ($this->option('url') ?: url('/webhooks/telegram'));
        $res = $bot->setWebhook($url);
        if (! ($res['ok'] ?? false)) {
            $this->error('Telegram refused: '.($res['description'] ?? 'unknown error'));

            return self::FAILURE;
        }
        $this->info("Webhook set to {$url}");

        return self::SUCCESS;
    }
}
