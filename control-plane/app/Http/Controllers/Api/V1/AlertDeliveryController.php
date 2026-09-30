<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Rules\WebhookUrl;

class AlertDeliveryController extends Controller
{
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
            'alert_slack_webhook' => ['nullable', 'string', 'max:2048', new WebhookUrl('slack')],
            'alert_discord_webhook' => ['nullable', 'string', 'max:2048', new WebhookUrl('discord')],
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

        if ($request->exists('alert_channel_email')
            || $request->exists('alert_channel_slack')
            || $request->exists('alert_channel_discord')) {
            $user->alert_channel_email = $request->boolean('alert_channel_email');
            $user->alert_channel_slack = $request->boolean('alert_channel_slack');
            $user->alert_channel_discord = $request->boolean('alert_channel_discord');
            $user->infra_email_enabled = $user->alert_channel_email;
        }

        if (array_key_exists('alert_slack_webhook', $data)) {
            $user->alert_slack_webhook = filled($data['alert_slack_webhook'] ?? null)
                ? trim((string) $data['alert_slack_webhook'])
                : null;
        }
        if (array_key_exists('alert_discord_webhook', $data)) {
            $user->alert_discord_webhook = filled($data['alert_discord_webhook'] ?? null)
                ? trim((string) $data['alert_discord_webhook'])
                : null;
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
        return [
            'alert_email' => $user->alert_email,
            'infra_email_enabled' => (bool) ($user->infra_email_enabled ?? true),
            'infra_email_digest_minutes' => (int) ($user->infra_email_digest_minutes ?? 30),
            'unreachable_alert_cooldown_minutes' => (int) ($user->unreachable_alert_cooldown_minutes ?? 360),
            'alert_channel_email' => (bool) ($user->alert_channel_email ?? $user->infra_email_enabled ?? true),
            'alert_channel_slack' => (bool) ($user->alert_channel_slack ?? false),
            'alert_channel_discord' => (bool) ($user->alert_channel_discord ?? false),
            'has_slack_webhook' => filled($user->alert_slack_webhook),
            'has_discord_webhook' => filled($user->alert_discord_webhook),
            // Allow editing: return current values to form (accounts are personal prefs).
            'alert_slack_webhook' => $user->alert_slack_webhook,
            'alert_discord_webhook' => $user->alert_discord_webhook,
        ];
    }
}
