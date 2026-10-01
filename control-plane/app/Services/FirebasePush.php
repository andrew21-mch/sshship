<?php

namespace App\Services;

use App\Models\PushDevice;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Optional FCM HTTP v1 delivery. Fully no-op when credentials / project are unset.
 */
final class FirebasePush
{
    public function serverConfigured(): bool
    {
        return filled(config('firebase.project_id'))
            && $this->serviceAccount() !== null;
    }

    public function webConfigured(): bool
    {
        $web = config('firebase.web', []);

        return filled($web['api_key'] ?? null)
            && filled($web['project_id'] ?? null)
            && filled($web['messaging_sender_id'] ?? null)
            && filled($web['app_id'] ?? null)
            && filled($web['vapid_key'] ?? null);
    }

    /**
     * Public web client config (safe to expose). Null when web push is not set up.
     *
     * @return array{apiKey: string, authDomain: string|null, projectId: string, messagingSenderId: string, appId: string, vapidKey: string}|null
     */
    public function webConfig(): ?array
    {
        if (! $this->webConfigured()) {
            return null;
        }

        $web = config('firebase.web');

        return [
            'apiKey' => (string) $web['api_key'],
            'authDomain' => filled($web['auth_domain'] ?? null) ? (string) $web['auth_domain'] : null,
            'projectId' => (string) $web['project_id'],
            'messagingSenderId' => (string) $web['messaging_sender_id'],
            'appId' => (string) $web['app_id'],
            'vapidKey' => (string) $web['vapid_key'],
        ];
    }

    public function wantsPush(User $user): bool
    {
        return $this->serverConfigured()
            && (bool) ($user->alert_channel_push ?? false)
            && PushDevice::query()->where('user_id', $user->id)->exists();
    }

    public function send(
        User $user,
        string $title,
        string $body,
        ?string $link = null,
        string $severity = 'critical',
        ?string $dedupeKey = null,
    ): void {
        if (! $this->serverConfigured() || ! (bool) ($user->alert_channel_push ?? false)) {
            return;
        }

        $tokens = PushDevice::query()
            ->where('user_id', $user->id)
            ->pluck('token')
            ->filter()
            ->unique()
            ->values();

        if ($tokens->isEmpty()) {
            return;
        }

        $accessToken = $this->accessToken();
        if (! $accessToken) {
            return;
        }

        $projectId = (string) config('firebase.project_id');
        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        foreach ($tokens as $token) {
            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => Str::limit($title, 100, ''),
                        'body' => Str::limit(preg_replace('/\s+/', ' ', $body) ?? $body, 180, ''),
                    ],
                    'data' => array_filter([
                        'title' => $title,
                        'body' => Str::limit($body, 1000, ''),
                        'link' => $link,
                        'severity' => $severity,
                        'dedupe_key' => $dedupeKey,
                        'source' => 'stackpilot',
                    ], fn ($v) => $v !== null && $v !== ''),
                    'webpush' => [
                        'fcm_options' => array_filter([
                            'link' => $link,
                        ]),
                        'headers' => [
                            'Urgency' => $severity === 'critical' ? 'high' : 'normal',
                        ],
                    ],
                ],
            ];

            try {
                $resp = Http::timeout(8)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->asJson()
                    ->post($url, $payload);

                if ($resp->status() === 404 || $resp->status() === 400) {
                    $error = (string) data_get($resp->json(), 'error.status', '');
                    if (in_array($error, ['NOT_FOUND', 'INVALID_ARGUMENT'], true)
                        || str_contains((string) $resp->body(), 'UNREGISTERED')
                        || str_contains((string) $resp->body(), 'INVALID_ARGUMENT')) {
                        PushDevice::query()->where('token', $token)->delete();
                    }
                }

                if (! $resp->successful()) {
                    Log::warning('FCM send failed', [
                        'status' => $resp->status(),
                        'body' => Str::limit($resp->body(), 500),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('FCM send exception', ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string}|null
     */
    private function serviceAccount(): ?array
    {
        $json = trim((string) config('firebase.credentials_json', ''));
        if ($json === '') {
            $path = trim((string) config('firebase.credentials', ''));
            if ($path === '' || ! is_readable($path)) {
                return null;
            }
            $json = (string) file_get_contents($path);
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            Log::warning('Firebase credentials JSON is invalid');

            return null;
        }

        if (! is_array($data)
            || empty($data['client_email'])
            || empty($data['private_key'])
            || empty($data['project_id'])) {
            return null;
        }

        return [
            'project_id' => (string) $data['project_id'],
            'client_email' => (string) $data['client_email'],
            'private_key' => (string) $data['private_key'],
        ];
    }

    private function accessToken(): ?string
    {
        $account = $this->serviceAccount();
        if (! $account) {
            return null;
        }

        $cacheKey = 'firebase:fcm:access_token:'.sha1($account['client_email']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $now = time();
            $jwt = JWT::encode([
                'iss' => $account['client_email'],
                'sub' => $account['client_email'],
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            ], $account['private_key'], 'RS256');

            $resp = Http::timeout(10)
                ->asForm()
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $resp->successful()) {
                Log::warning('Firebase OAuth token failed', [
                    'status' => $resp->status(),
                    'body' => Str::limit($resp->body(), 400),
                ]);

                return null;
            }

            $token = $resp->json('access_token');
            if (! is_string($token) || $token === '') {
                return null;
            }

            Cache::put($cacheKey, $token, now()->addMinutes(45));

            return $token;
        } catch (\Throwable $e) {
            Log::warning('Firebase OAuth exception', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
