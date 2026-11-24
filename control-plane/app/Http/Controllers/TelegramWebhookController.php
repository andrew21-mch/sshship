<?php

namespace App\Http\Controllers;

use App\Services\Messaging\TelegramBot;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function handle(Request $request, TelegramBot $bot)
    {
        // Telegram echoes the secret we registered with setWebhook in this header.
        $expected = (string) config('services.telegram.webhook_secret', '');
        $given = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if ($expected === '' || ! hash_equals($expected, $given)) {
            return response('unauthorized', 401);
        }

        $bot->handleUpdate($request->all());

        return response('ok', 200);
    }
}
