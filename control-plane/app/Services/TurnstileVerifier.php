<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileVerifier
{
    public function verify(string $token, ?string $ipAddress): bool
    {
        $secret = (string) config('services.turnstile.secret_key', '');
        $expectedHostname = strtolower(rtrim((string) config('services.turnstile.expected_hostname', ''), '.'));

        if ($secret === '' || $expectedHostname === '') {
            Log::error('Turnstile is enabled but its server configuration is incomplete.');

            return false;
        }

        $payload = [
            'secret' => $secret,
            'response' => $token,
        ];

        if (is_string($ipAddress) && $ipAddress !== '') {
            $payload['remoteip'] = $ipAddress;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', $payload);
        } catch (ConnectionException $exception) {
            Log::warning('Turnstile verification service could not be reached.', [
                'exception' => $exception::class,
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('Turnstile verification service returned an unsuccessful HTTP status.', [
                'status' => $response->status(),
            ]);

            return false;
        }

        $result = $response->json();
        $hostname = is_array($result) && is_string($result['hostname'] ?? null)
            ? strtolower(rtrim($result['hostname'], '.'))
            : '';

        return is_array($result)
            && ($result['success'] ?? false) === true
            && $hostname !== ''
            && hash_equals($expectedHostname, $hostname);
    }
}
