<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Executor\ExecutorClient;
use App\Services\Secrets\KmsEnvelopeCipher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class SystemStatusController extends Controller
{
    public function index(Request $request, ExecutorClient $executorClient)
    {
        $checks = [];

        try {
            DB::connection()->getPdo();
            $checks['database'] = ['ok' => true, 'label' => 'Database', 'detail' => 'Connection OK'];
        } catch (\Throwable $e) {
            $checks['database'] = ['ok' => false, 'label' => 'Database', 'detail' => $e->getMessage()];
        }

        try {
            $conn = Redis::connection();
            $pong = $conn->ping();
            $ok   = $pong === true || $pong === '+PONG' || $pong === 'PONG';
            $checks['redis'] = [
                'ok'     => $ok,
                'label'  => 'Redis',
                'detail' => $ok ? 'PING OK' : (is_scalar($pong) ? (string) $pong : 'Unexpected response'),
            ];
        } catch (\Throwable $e) {
            $checks['redis'] = ['ok' => false, 'label' => 'Redis', 'detail' => $e->getMessage()];
        }

        $queue = config('queue.default');
        $checks['queue'] = [
            'ok'     => true,
            'label'  => 'Queue driver',
            'detail' => 'Using '.($queue ?? 'unknown').' — workers must be running (e.g. php artisan queue:work)',
        ];

        $secret = config('executor.shared_secret');
        $checks['executor_secret'] = [
            'ok'     => is_string($secret) && $secret !== '',
            'label'  => 'Executor shared secret',
            'detail' => (is_string($secret) && $secret !== '') ? 'EXECUTOR_SHARED_SECRET is set' : 'Set EXECUTOR_SHARED_SECRET in .env',
        ];

        $health              = $executorClient->health();
        $checks['executor']  = [
            'ok'     => $health['ok'],
            'label'  => 'Executor HTTP',
            'detail' => $health['detail'].' ('.rtrim((string) config('executor.url'), '/').'/health)',
        ];

        $mailDriver = config('mail.default');
        $checks['mail'] = [
            'ok'     => $mailDriver !== 'log' && $mailDriver !== 'array',
            'label'  => 'Outbound mail',
            'detail' => $mailDriver === 'log' || $mailDriver === 'array'
                ? 'Driver "'.$mailDriver.'" — emails are not delivered (dev only)'
                : 'Driver: '.$mailDriver,
        ];

        $stripe = config('cashier.secret');
        $checks['stripe'] = [
            'ok'     => is_string($stripe) && $stripe !== '',
            'label'  => 'Stripe (billing)',
            'detail' => (is_string($stripe) && $stripe !== '')
                ? 'STRIPE_SECRET is set'
                : 'Optional — set STRIPE_SECRET for paid checkout',
        ];

        foreach (app(\App\Services\Billing\Gateways\GatewayRegistry::class)->all() as $code => $gw) {
            if ($code === 'stripe') {
                continue;
            }
            $extra = $code === 'tranzak' && $gw->isConfigured() && (string) config('stackpilot.billing.tranzak_webhook_auth_key') === ''
                ? ' — TRANZAK_WEBHOOK_AUTH_KEY missing: webhooks are rejected, payments confirm via 5-min reconcile only'
                : '';
            $checks['gateway_'.$code] = [
                'ok'     => $gw->isConfigured() && $extra === '',
                'label'  => ucfirst($code).' (payments)',
                'detail' => $gw->isConfigured()
                    ? 'Configured for '.implode(', ', $gw->countries()).$extra
                    : 'Optional — add keys in .env to offer it at checkout',
            ];
        }
        $sms = app(\App\Services\Messaging\SmsGateway::class)->provider();
        $checks['sms'] = ['ok' => $sms !== null, 'label' => 'SMS', 'detail' => $sms ? 'Provider: '.$sms : "Optional — set AFRICASTALKING_* (or TWILIO_*)"];
        $wa = app(\App\Services\Messaging\WhatsAppSender::class)->isConfigured();
        $checks['whatsapp'] = ['ok' => $wa, 'label' => 'WhatsApp', 'detail' => $wa ? 'Cloud API configured (templates must be approved)' : 'Optional — set WHATSAPP_TOKEN + WHATSAPP_PHONE_NUMBER_ID'];
        $tg = app(\App\Services\Messaging\TelegramBot::class)->isConfigured() && filled(config('services.telegram.webhook_secret'));
        $checks['telegram'] = ['ok' => $tg, 'label' => 'Telegram bot', 'detail' => $tg ? 'Configured — run php artisan telegram:set-webhook once' : 'Optional — set TELEGRAM_BOT_TOKEN, TELEGRAM_BOT_USERNAME, TELEGRAM_WEBHOOK_SECRET'];
        $fxAge = \App\Models\FxRate::query()->where('base', 'USD')->max('fetched_at');
        $checks['fx'] = [
            'ok'     => $fxAge !== null && \Illuminate\Support\Carbon::parse($fxAge)->gt(now()->subHours((int) config('stackpilot.billing.fx_max_age_hours', 72))),
            'label'  => 'FX rates',
            'detail' => $fxAge ? 'Last refreshed '.\Illuminate\Support\Carbon::parse($fxAge)->diffForHumans() : 'Never fetched — run php artisan billing:fx-refresh',
        ];

        $kms = KmsEnvelopeCipher::healthCheck();
        $checks['kms'] = [
            'ok'     => $kms['ok'],
            'label'  => 'AWS KMS (secrets)',
            'detail' => KmsEnvelopeCipher::isEnabled()
                ? $kms['detail'].' — '.(string) config('stackpilot.secrets.kms_key_id')
                : 'Optional — set STACKPILOT_SECRETS_KMS_KEY_ID for envelope encryption (sp3)',
        ];

        return view('admin.system-status', [
            'title'  => 'Platform health',
            'checks' => $checks,
        ]);
    }
}
