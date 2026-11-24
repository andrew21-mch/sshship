<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * SMS delivery. Africa's Talking is used when configured (local rates and sender IDs across
 * Kenya, Nigeria, Uganda, Tanzania, Rwanda, Malawi, Cameroon…); Twilio is the fallback.
 */
class SmsGateway
{
    public function isConfigured(): bool
    {
        return $this->provider() !== null;
    }

    /** 'africastalking' | 'twilio' | null */
    public function provider(): ?string
    {
        if (filled(config('services.africastalking.username')) && filled(config('services.africastalking.api_key'))) {
            return 'africastalking';
        }
        if (filled(config('services.twilio.sid')) && filled(config('services.twilio.token')) && filled(config('services.twilio.from'))) {
            return 'twilio';
        }

        return null;
    }

    /**
     * @param  string  $to  E.164 with or without "+"
     */
    public function send(string $to, string $text): bool
    {
        $to = '+'.ltrim(preg_replace('/[^\d+]/', '', $to) ?? '', '+');
        if (strlen($to) < 8) {
            return false;
        }
        $text = Str::limit(trim($text), 320, '');

        try {
            return match ($this->provider()) {
                'africastalking' => $this->viaAfricasTalking($to, $text),
                'twilio' => $this->viaTwilio($to, $text),
                default => false,
            };
        } catch (\Throwable $e) {
            Log::warning('SMS send failed', ['provider' => $this->provider(), 'error' => $e->getMessage()]);

            return false;
        }
    }

    private function viaAfricasTalking(string $to, string $text): bool
    {
        $username = (string) config('services.africastalking.username');
        $base = $username === 'sandbox'
            ? 'https://api.sandbox.africastalking.com'
            : 'https://api.africastalking.com';

        $form = array_filter([
            'username' => $username,
            'to' => $to,
            'message' => $text,
            'from' => config('services.africastalking.from'),
        ], static fn ($v) => filled($v));

        $res = Http::timeout(10)
            ->withHeaders(['apiKey' => (string) config('services.africastalking.api_key')])
            ->acceptJson()
            ->asForm()
            ->post($base.'/version1/messaging', $form);

        $recipients = (array) data_get($res->json(), 'SMSMessageData.Recipients', []);
        $ok = $res->successful() && collect($recipients)->contains(
            fn ($r) => in_array((int) ($r['statusCode'] ?? 0), [100, 101, 102], true)
        );
        if (! $ok) {
            Log::warning("Africa's Talking SMS not accepted", [
                'status' => $res->status(),
                'message' => data_get($res->json(), 'SMSMessageData.Message'),
            ]);
        }

        return $ok;
    }

    private function viaTwilio(string $to, string $text): bool
    {
        $sid = (string) config('services.twilio.sid');

        Http::timeout(8)
            ->withBasicAuth($sid, (string) config('services.twilio.token'))
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'From' => (string) config('services.twilio.from'),
                'To' => $to,
                'Body' => $text,
            ])
            ->throw();

        return true;
    }
}
