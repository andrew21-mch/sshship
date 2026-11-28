<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Messaging\SmsGateway;
use App\Services\Messaging\TelegramBot;
use App\Services\Messaging\WhatsAppSender;
use App\Http\Controllers\Controller;
use App\Models\PushDevice;
use App\Models\WebPushSubscription;
use App\Services\WebPush\VapidKeys;
use App\Models\User;
use App\Rules\WebhookUrl;
use App\Services\CriticalOutbound;
use App\Services\FirebasePush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlertDeliveryController extends Controller
{
    public function __construct(
        private readonly FirebasePush $firebase,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'delivery' => $this->payload($request->user()),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'alert_email' => ['nullable', 'email', 'max:255'],
            'infra_email_digest_minutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
            'unreachable_alert_cooldown_minutes' => ['sometimes', 'integer', 'min:60', 'max:10080'],
            'alert_channel_email' => ['sometimes', 'boolean'],
            'alert_channel_slack' => ['sometimes', 'boolean'],
            'alert_channel_discord' => ['sometimes', 'boolean'],
            'alert_channel_pagerduty' => ['sometimes', 'boolean'],
            'alert_channel_opsgenie' => ['sometimes', 'boolean'],
            'alert_channel_webhook' => ['sometimes', 'boolean'],
            'alert_channel_sms' => ['sometimes', 'boolean'],
            'alert_channel_whatsapp' => ['sometimes', 'boolean'],
            'alert_channel_telegram' => ['sometimes', 'boolean'],
            'alert_channel_push' => ['sometimes', 'boolean'],
            'alert_slack_webhook' => ['nullable', 'string', 'max:2048', new WebhookUrl('slack')],
            'alert_discord_webhook' => ['nullable', 'string', 'max:2048', new WebhookUrl('discord')],
            'alert_pagerduty_routing_key' => ['nullable', 'string', 'max:128'],
            'alert_opsgenie_api_key' => ['nullable', 'string', 'max:255'],
            'alert_opsgenie_responders' => ['nullable', 'string', 'max:512'],
            'alert_outbound_webhook' => ['nullable', 'string', 'max:2048', new WebhookUrl('generic')],
            'alert_sms_phone' => ['nullable', 'string', 'max:32', 'regex:/^\+[1-9]\d{6,14}$/'],
            'alert_critical_min_severity' => ['sometimes', 'string', Rule::in(CriticalOutbound::SEVERITIES)],
            'alert_mute_until' => ['nullable', 'date'],
            'clear_mute' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('alert_email', $data)) {
            $user->alert_email = filled($data['alert_email'] ?? null)
                ? strtolower(trim((string) $data['alert_email']))
                : null;
        }
        if (array_key_exists('infra_email_digest_minutes', $data)) {
            $user->infra_email_digest_minutes = (int) $data['infra_email_digest_minutes'];
        }
        if (array_key_exists('unreachable_alert_cooldown_minutes', $data)) {
            $user->unreachable_alert_cooldown_minutes = (int) $data['unreachable_alert_cooldown_minutes'];
        }

        foreach ([
            'alert_channel_email',
            'alert_channel_slack',
            'alert_channel_discord',
            'alert_channel_pagerduty',
            'alert_channel_opsgenie',
            'alert_channel_webhook',
            'alert_channel_sms',
            'alert_channel_whatsapp',
            'alert_channel_push',
        ] as $flag) {
            if ($request->exists($flag)) {
                $user->{$flag} = $request->boolean($flag);
            }
        }

        if ($request->exists('alert_channel_email')) {
            $user->infra_email_enabled = $user->alert_channel_email;
        }

        // Push only sticks if browser Web Push or Firebase is available on this deploy.
        if ($request->exists('alert_channel_push') && $user->alert_channel_push && ! $this->pushReady()) {
            $user->alert_channel_push = false;
        }

        foreach ([
            'alert_slack_webhook',
            'alert_discord_webhook',
            'alert_pagerduty_routing_key',
            'alert_opsgenie_api_key',
            'alert_opsgenie_responders',
            'alert_outbound_webhook',
            'alert_sms_phone',
        ] as $field) {
            if (array_key_exists($field, $data)) {
                $user->{$field} = filled($data[$field] ?? null) ? trim((string) $data[$field]) : null;
            }
        }

        if (array_key_exists('alert_critical_min_severity', $data)) {
            $user->alert_critical_min_severity = $data['alert_critical_min_severity'];
        }

        if ($request->boolean('clear_mute')) {
            $user->alert_mute_until = null;
        } elseif (array_key_exists('alert_mute_until', $data)) {
            $user->alert_mute_until = filled($data['alert_mute_until'] ?? null)
                ? $data['alert_mute_until']
                : null;
        }

        // Telegram can only be enabled once a chat is linked (linking happens via the bot).
        if (array_key_exists('alert_channel_telegram', $data)) {
            $user->alert_channel_telegram = (bool) $data['alert_channel_telegram'] && filled($user->telegram_chat_id);
        }

        $user->save();

        return response()->json([
            'delivery' => $this->payload($user->fresh()),
            'status' => 'Alert delivery settings updated.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user): array
    {
        $firebaseReady = $this->firebase->serverConfigured() && $this->firebase->webConfigured();
        $webPush = app(VapidKeys::class);

        return [
            'alert_email' => $user->alert_email,
            'infra_email_enabled' => (bool) ($user->infra_email_enabled ?? true),
            'infra_email_digest_minutes' => (int) ($user->infra_email_digest_minutes ?? 30),
            'unreachable_alert_cooldown_minutes' => (int) ($user->unreachable_alert_cooldown_minutes ?? 360),
            'alert_channel_email' => (bool) ($user->alert_channel_email ?? $user->infra_email_enabled ?? true),
            'alert_channel_slack' => (bool) ($user->alert_channel_slack ?? false),
            'alert_channel_discord' => (bool) ($user->alert_channel_discord ?? false),
            'alert_channel_pagerduty' => (bool) ($user->alert_channel_pagerduty ?? false),
            'alert_channel_opsgenie' => (bool) ($user->alert_channel_opsgenie ?? false),
            'alert_channel_webhook' => (bool) ($user->alert_channel_webhook ?? false),
            'alert_channel_sms' => (bool) ($user->alert_channel_sms ?? false),
            'alert_channel_whatsapp' => (bool) ($user->alert_channel_whatsapp ?? false),
            'alert_channel_telegram' => (bool) ($user->alert_channel_telegram ?? false),
            'telegram_connected' => filled($user->telegram_chat_id),
            'telegram_configured' => app(TelegramBot::class)->isConfigured(),
            'telegram_connect_url' => route('monitoring.index', ['settings' => 1]),
            'whatsapp_configured' => app(WhatsAppSender::class)->isConfigured(),
            'sms_provider' => app(SmsGateway::class)->provider(),
            'alert_channel_push' => (bool) ($user->alert_channel_push ?? false) && $this->pushReady(),
            'has_slack_webhook' => filled($user->alert_slack_webhook),
            'has_discord_webhook' => filled($user->alert_discord_webhook),
            'has_pagerduty_key' => filled($user->alert_pagerduty_routing_key),
            'has_opsgenie_key' => filled($user->alert_opsgenie_api_key),
            'has_outbound_webhook' => filled($user->alert_outbound_webhook),
            'has_sms_phone' => filled($user->alert_sms_phone),
            'alert_slack_webhook' => $user->alert_slack_webhook,
            'alert_discord_webhook' => $user->alert_discord_webhook,
            'alert_pagerduty_routing_key' => $user->alert_pagerduty_routing_key,
            'alert_opsgenie_api_key' => $user->alert_opsgenie_api_key,
            'alert_opsgenie_responders' => $user->alert_opsgenie_responders,
            'alert_outbound_webhook' => $user->alert_outbound_webhook,
            'alert_sms_phone' => $user->alert_sms_phone,
            'alert_critical_min_severity' => $user->alert_critical_min_severity ?: CriticalOutbound::SEVERITY_CRITICAL,
            'alert_mute_until' => $user->alert_mute_until?->toIso8601String(),
            'sms_configured' => app(SmsGateway::class)->isConfigured(),
            'firebase_configured' => $firebaseReady,
            'firebase_web' => $this->firebase->webConfig(),
            'push_device_count' => PushDevice::query()->where('user_id', $user->id)->count(),
            'web_push_available' => $webPush->available(),
            'web_push_public_key' => $webPush->available() ? $webPush->publicKey() : null,
            'web_push_device_count' => WebPushSubscription::query()->where('user_id', $user->id)->count(),
            'alert_push_min_severity' => $user->alert_push_min_severity ?: 'critical',
            'alert_push_recoveries' => (bool) ($user->alert_push_recoveries ?? true),
        ];
    }

    private function pushReady(): bool
    {
        return app(VapidKeys::class)->available()
            || ($this->firebase->serverConfigured() && $this->firebase->webConfigured());
    }
}
