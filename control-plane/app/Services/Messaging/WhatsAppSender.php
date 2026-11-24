<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * WhatsApp Cloud API (Meta Graph). Outside a 24h customer-service window WhatsApp only allows
 * pre-approved template messages, so every send here is a template with text parameters.
 *
 * Create these templates in WhatsApp Manager (category "Utility"):
 *  - sshship_alert   body: "{{1}} — {{2}}"
 *  - sshship_renewal body: "Your sshship {{2}} plan for {{1}} {{3}}. Renew: {{4}}"
 */
class WhatsAppSender
{
    public function isConfigured(): bool
    {
        return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_number_id'));
    }

    public function sendAlert(string $to, string $title, string $details): bool
    {
        return $this->sendTemplate($to, (string) config('services.whatsapp.alert_template'), [$title, $details], $this->languageFor(app()->getLocale()));
    }

    public function sendRenewal(string $to, string $workspace, string $plan, string $when, string $link): bool
    {
        return $this->sendTemplate($to, (string) config('services.whatsapp.renewal_template'), [$workspace, $plan, $when, $link], $this->languageFor(app()->getLocale()));
    }

    /** Use the UI locale when a template translation for it is approved, else the default language. */
    private function languageFor(string $locale): ?string
    {
        return in_array($locale, (array) config('services.whatsapp.template_languages', []), true) ? $locale : null;
    }

    /**
     * @param  list<string>  $params
     */
    public function sendTemplate(string $to, string $template, array $params, ?string $language = null): bool
    {
        if (! $this->isConfigured() || $template === '') {
            return false;
        }
        $to = preg_replace('/\D+/', '', $to) ?? '';
        if (strlen($to) < 8) {
            return false;
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            config('services.whatsapp.graph_version', 'v21.0'),
            config('services.whatsapp.phone_number_id'),
        );

        try {
            $res = Http::timeout(10)
                ->withToken((string) config('services.whatsapp.token'))
                ->acceptJson()
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => $language ?? (string) config('services.whatsapp.template_language', 'en')],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => array_map(
                                fn (string $p) => ['type' => 'text', 'text' => self::param($p)],
                                $params,
                            ),
                        ]],
                    ],
                ]);

            if (! $res->successful()) {
                Log::warning('WhatsApp send failed', [
                    'status' => $res->status(),
                    'error' => data_get($res->json(), 'error.message'),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('WhatsApp send failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** Template params may not contain newlines/tabs or 4+ consecutive spaces. */
    public static function param(string $text): string
    {
        $one = preg_replace('/\s+/u', ' ', trim($text)) ?? '';

        return Str::limit($one, 900, '…') ?: '-';
    }
}
