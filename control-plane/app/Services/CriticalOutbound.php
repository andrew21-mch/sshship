<?php

namespace App\Services;

use App\Models\Server;
use App\Models\User;
use App\Rules\WebhookUrl;
use App\Services\Messaging\SmsGateway;
use App\Services\Messaging\TelegramBot;
use App\Services\Messaging\WhatsAppSender;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Critical-path outbound delivery: PagerDuty, Opsgenie, generic webhook, SMS (Africa's Talking /
 * Twilio), WhatsApp, Telegram, push.
 * Severity gates which sinks fire; recovery resolves PD/Opsgenie when dedupe key is known.
 */
final class CriticalOutbound
{
    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    /** @var list<string> */
    public const SEVERITIES = [self::SEVERITY_INFO, self::SEVERITY_WARNING, self::SEVERITY_CRITICAL];

    public function __construct(
        private readonly AlertChannels $channels,
        private readonly SmsGateway $sms,
        private readonly WhatsAppSender $whatsapp,
        private readonly TelegramBot $telegram,
    ) {}

    /**
     * @param  array{dedupe_key?: string, source?: string, component?: string, link?: string|null, severity?: string}  $meta
     */
    public function trigger(
        User $user,
        string $title,
        string $body,
        ?Server $server = null,
        array $meta = [],
        ?array $allowedChannels = null,
    ): void {
        $severity = $this->normalizeSeverity($meta['severity'] ?? self::SEVERITY_CRITICAL);
        if (! $this->passesMinSeverity($user, $severity)) {
            return;
        }

        $dedupe = (string) ($meta['dedupe_key'] ?? Str::slug($title).'-'.($server?->id ?? 'fleet'));
        $link = $meta['link'] ?? null;
        $source = (string) ($meta['source'] ?? 'stackpilot');
        $component = (string) ($meta['component'] ?? ($server?->name ?? 'infrastructure'));

        $allow = static fn (string $ch) => $allowedChannels === null || in_array($ch, $allowedChannels, true);

        if ($allow('pagerduty') && $this->wantsPagerDuty($user)) {
            $this->postPagerDuty($user, 'trigger', $title, $body, $dedupe, $severity, $source, $component, $link);
        }

        if ($allow('opsgenie') && $this->wantsOpsgenie($user)) {
            $this->postOpsgenie($user, 'create', $title, $body, $dedupe, $severity, $source, $link);
        }

        if ($allow('webhook') && $this->wantsWebhook($user)) {
            $this->postOutboundWebhook($user, 'trigger', $title, $body, $dedupe, $severity, $source, $component, $link, $server);
        }

        // Paid channels (SMS, WhatsApp) only for critical; Telegram is free so it gets everything that passes.
        if ($allow('sms') && $severity === self::SEVERITY_CRITICAL && $this->wantsSms($user)) {
            $this->sms->send((string) $user->alert_sms_phone, $this->smsBody($title, $body));
        }

        if ($allow('whatsapp') && $severity === self::SEVERITY_CRITICAL && $this->wantsWhatsApp($user)) {
            $this->whatsapp->sendAlert((string) $user->alert_sms_phone, $title, Str::limit(trim($body), 600, '…').($link ? ' '.$link : ''));
        }

        if ($allow('telegram') && $this->wantsTelegram($user)) {
            $icon = $severity === self::SEVERITY_CRITICAL ? '🔴' : ($severity === self::SEVERITY_WARNING ? '🟠' : 'ℹ️');
            $this->telegram->sendToUser($user, "{$icon} {$title}\n\n".trim($body).($link ? "\n\n{$link}" : ''));
        }

        if ($allow('push')) {
            // Deduped with the push already sent alongside Slack for the same alert.
            app(\App\Services\WebPush\PushAlerts::class)->deliverToUser($user, $server, [
                'title' => $title,
                'body' => $body,
                'link' => $link,
                'severity' => $severity,
                'dedupe_key' => $dedupe,
            ]);
        }
    }

    /**
     * @param  array{dedupe_key?: string, link?: string|null, severity?: string}  $meta
     */
    public function resolve(
        User $user,
        string $title,
        string $body,
        ?Server $server = null,
        array $meta = [],
        ?array $allowedChannels = null,
    ): void {
        $severity = $this->normalizeSeverity($meta['severity'] ?? self::SEVERITY_INFO);
        $dedupe = (string) ($meta['dedupe_key'] ?? Str::slug($title).'-'.($server?->id ?? 'fleet'));
        $link = $meta['link'] ?? null;
        $allow = static fn (string $ch) => $allowedChannels === null || in_array($ch, $allowedChannels, true);

        if ($allow('pagerduty') && $this->wantsPagerDuty($user)) {
            $this->postPagerDuty($user, 'resolve', $title, $body, $dedupe, $severity, 'stackpilot', $server?->name ?? 'infrastructure', $link);
        }

        if ($allow('opsgenie') && $this->wantsOpsgenie($user)) {
            $this->postOpsgenie($user, 'close', $title, $body, $dedupe, $severity, 'stackpilot', $link);
        }

        if ($allow('webhook') && $this->wantsWebhook($user)) {
            $this->postOutboundWebhook($user, 'resolve', $title, $body, $dedupe, $severity, 'stackpilot', $server?->name ?? 'infrastructure', $link, $server);
        }

        if ($allow('telegram') && $this->wantsTelegram($user)) {
            $this->telegram->sendToUser($user, "🟢 {$title}\n\n".trim($body));
        }
    }

    public function wantsPagerDuty(User $user): bool
    {
        return (bool) ($user->alert_channel_pagerduty ?? false)
            && filled(trim((string) ($user->alert_pagerduty_routing_key ?? '')));
    }

    public function wantsOpsgenie(User $user): bool
    {
        return (bool) ($user->alert_channel_opsgenie ?? false)
            && filled(trim((string) ($user->alert_opsgenie_api_key ?? '')));
    }

    public function wantsWebhook(User $user): bool
    {
        $url = trim((string) ($user->alert_outbound_webhook ?? ''));

        return (bool) ($user->alert_channel_webhook ?? false)
            && $url !== ''
            && WebhookUrl::isAllowed($url, 'generic');
    }

    public function wantsSms(User $user): bool
    {
        return (bool) ($user->alert_channel_sms ?? false)
            && filled(trim((string) ($user->alert_sms_phone ?? '')))
            && $this->sms->isConfigured();
    }

    public function wantsWhatsApp(User $user): bool
    {
        return (bool) ($user->alert_channel_whatsapp ?? false)
            && filled(trim((string) ($user->alert_sms_phone ?? '')))
            && $this->whatsapp->isConfigured();
    }

    public function wantsTelegram(User $user): bool
    {
        return (bool) ($user->alert_channel_telegram ?? false)
            && filled($user->telegram_chat_id)
            && filled(config('services.telegram.bot_token'));
    }

    public function passesMinSeverity(User $user, string $severity): bool
    {
        $min = $this->normalizeSeverity($user->alert_critical_min_severity ?? self::SEVERITY_CRITICAL);
        $rank = [self::SEVERITY_INFO => 1, self::SEVERITY_WARNING => 2, self::SEVERITY_CRITICAL => 3];

        return ($rank[$severity] ?? 3) >= ($rank[$min] ?? 3);
    }

    public function normalizeSeverity(string $severity): string
    {
        $s = strtolower(trim($severity));

        return in_array($s, self::SEVERITIES, true) ? $s : self::SEVERITY_CRITICAL;
    }

    private function postPagerDuty(
        User $user,
        string $action,
        string $title,
        string $body,
        string $dedupe,
        string $severity,
        string $source,
        string $component,
        ?string $link,
    ): void {
        $routingKey = trim((string) $user->alert_pagerduty_routing_key);
        $pdSeverity = match ($severity) {
            self::SEVERITY_INFO => 'info',
            self::SEVERITY_WARNING => 'warning',
            default => 'critical',
        };

        $payload = [
            'routing_key' => $routingKey,
            'event_action' => $action,
            'dedup_key' => Str::limit($dedupe, 255, ''),
        ];

        if ($action === 'trigger') {
            $payload['payload'] = [
                'summary' => Str::limit($title, 1024, ''),
                'source' => Str::limit($source, 255, ''),
                'severity' => $pdSeverity,
                'component' => Str::limit($component, 255, ''),
                'custom_details' => [
                    'body' => Str::limit($body, 4000, ''),
                    'link' => $link,
                ],
            ];
            if ($link) {
                $payload['links'] = [['href' => $link, 'text' => 'Open in sshship']];
            }
        }

        try {
            Http::timeout(8)
                ->acceptJson()
                ->post('https://events.pagerduty.com/v2/enqueue', $payload)
                ->throw();
        } catch (\Throwable $e) {
            Log::warning('PagerDuty alert failed', ['error' => $e->getMessage()]);
        }
    }

    private function postOpsgenie(
        User $user,
        string $action,
        string $title,
        string $body,
        string $dedupe,
        string $severity,
        string $source,
        ?string $link,
    ): void {
        $apiKey = trim((string) $user->alert_opsgenie_api_key);
        $alias = Str::limit($dedupe, 512, '');
        $base = rtrim((string) config('services.opsgenie.base_url', 'https://api.opsgenie.com'), '/');

        try {
            if ($action === 'close') {
                Http::timeout(8)
                    ->withHeaders(['Authorization' => 'GenieKey '.$apiKey])
                    ->post($base.'/v2/alerts/'.$alias.'/close?identifierType=alias', [
                        'note' => Str::limit($body, 15000, ''),
                        'source' => $source,
                    ])
                    ->throw();

                return;
            }

            $priority = match ($severity) {
                self::SEVERITY_INFO => 'P5',
                self::SEVERITY_WARNING => 'P3',
                default => 'P1',
            };

            $payload = [
                'message' => Str::limit($title, 130, ''),
                'alias' => $alias,
                'description' => Str::limit($body, 15000, ''),
                'priority' => $priority,
                'source' => $source,
            ];

            if ($link) {
                $payload['details'] = ['link' => $link];
            }

            $responders = trim((string) ($user->alert_opsgenie_responders ?? ''));
            if ($responders !== '') {
                $payload['responders'] = collect(preg_split('/\s*,\s*/', $responders) ?: [])
                    ->filter()
                    ->map(fn (string $id) => ['type' => 'team', 'name' => $id])
                    ->values()
                    ->all();
            }

            Http::timeout(8)
                ->withHeaders(['Authorization' => 'GenieKey '.$apiKey])
                ->post($base.'/v2/alerts', $payload)
                ->throw();
        } catch (\Throwable $e) {
            Log::warning('Opsgenie alert failed', ['error' => $e->getMessage()]);
        }
    }

    private function postOutboundWebhook(
        User $user,
        string $action,
        string $title,
        string $body,
        string $dedupe,
        string $severity,
        string $source,
        string $component,
        ?string $link,
        ?Server $server,
    ): void {
        $url = trim((string) $user->alert_outbound_webhook);
        if (! WebhookUrl::isAllowed($url, 'generic')) {
            return;
        }

        $payload = [
            'version' => 1,
            'action' => $action,
            'severity' => $severity,
            'title' => $title,
            'body' => $body,
            'dedupe_key' => $dedupe,
            'source' => $source,
            'component' => $component,
            'link' => $link,
            'server' => $server ? [
                'id' => $server->public_id ?? $server->id,
                'name' => $server->name,
                'host' => $server->host,
            ] : null,
            'fired_at' => now()->toIso8601String(),
        ];

        try {
            Http::timeout(8)
                ->acceptJson()
                ->asJson()
                ->post($url, $payload)
                ->throw();
        } catch (\Throwable $e) {
            Log::warning('Outbound webhook alert failed', [
                'error' => $e->getMessage(),
                'host' => parse_url($url, PHP_URL_HOST),
            ]);
        }
    }

    private function smsBody(string $title, string $body): string
    {
        $plain = trim($title."\n".Str::limit(preg_replace('/\s+/', ' ', $body) ?? $body, 200, ''));

        return 'sshship: '.$plain;
    }
}
