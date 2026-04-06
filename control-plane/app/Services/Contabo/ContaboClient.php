<?php

namespace App\Services\Contabo;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class ContaboClient
{
    private const TOKEN_CACHE_KEY = 'contabo.oauth.access_token.v1';

    private function apiBase(): string
    {
        return rtrim((string) config('vps_reseller.contabo.api_base', 'https://api.contabo.com'), '/');
    }

    private function tokenUrl(): string
    {
        return (string) config('vps_reseller.contabo.token_url', 'https://auth.contabo.com/auth/realms/contabo/protocol/openid-connect/token');
    }

    private function creds(): array
    {
        $clientId = (string) config('vps_reseller.contabo.client_id');
        $clientSecret = (string) config('vps_reseller.contabo.client_secret');
        $username = (string) config('vps_reseller.contabo.api_user');
        $password = (string) config('vps_reseller.contabo.api_password');

        if ($clientId === '' || $clientSecret === '' || $username === '' || $password === '') {
            throw new RuntimeException('Contabo credentials are not configured.');
        }

        return [$clientId, $clientSecret, $username, $password];
    }

    private function accessToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        [$clientId, $clientSecret, $username, $password] = $this->creds();

        $resp = Http::asForm()
            ->timeout(15)
            ->connectTimeout(10)
            ->post($this->tokenUrl(), [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'username' => $username,
                'password' => $password,
                'grant_type' => 'password',
            ]);

        if ($resp->failed()) {
            throw new RuntimeException('Contabo token HTTP '.$resp->status().': '.($resp->body() ?: 'empty response'));
        }

        $json = $resp->json() ?? [];
        $token = $json['access_token'] ?? null;
        $expiresIn = $json['expires_in'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Contabo token response missing access_token.');
        }

        $ttl = (is_int($expiresIn) ? $expiresIn : (is_numeric($expiresIn) ? (int) $expiresIn : 300));
        $ttl = max(30, $ttl - 30);
        Cache::put(self::TOKEN_CACHE_KEY, $token, $ttl);

        return $token;
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders([
            'Authorization' => 'Bearer '.$this->accessToken(),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'x-request-id' => (string) Str::uuid(),
            'x-trace-id' => (string) Str::uuid(),
        ])->timeout(30)->connectTimeout(10);
    }

    /**
     * Create a secret for an SSH public key and return Contabo secretId (int).
     */
    public function createSshKeySecret(string $name, string $publicKey): int
    {
        $resp = $this->http()->post($this->apiBase().'/v1/secrets', [
            'name' => $name,
            'value' => $publicKey,
            'type' => 'ssh',
        ]);

        if ($resp->failed()) {
            throw new RuntimeException('Contabo create secret HTTP '.$resp->status().': '.Str::limit($resp->body(), 200));
        }

        $data = $resp->json('data.0') ?? null;
        $secretId = $data['secretId'] ?? null;
        if (is_int($secretId)) {
            return $secretId;
        }
        if (is_string($secretId) && ctype_digit($secretId)) {
            return (int) $secretId;
        }

        throw new RuntimeException('Contabo create secret response missing secretId.');
    }

    /**
     * Create a compute instance. Returns instanceId (int).
     *
     * @param  array{imageId: string, productId: string, region: string, sshKeySecretIds: int[], displayName?: string, period?: int, defaultUser?: string, userData?: string|null}  $payload
     */
    public function createInstance(array $payload): int
    {
        $body = [
            'imageId' => $payload['imageId'],
            'productId' => $payload['productId'],
            'region' => $payload['region'],
            'sshKeys' => $payload['sshKeySecretIds'],
            'displayName' => $payload['displayName'] ?? 'VPS',
            'period' => $payload['period'] ?? 1,
            'defaultUser' => $payload['defaultUser'] ?? 'root',
        ];

        if (array_key_exists('userData', $payload) && is_string($payload['userData'])) {
            $body['userData'] = $payload['userData'];
        }

        $resp = $this->http()->post($this->apiBase().'/v1/compute/instances', $body);

        if ($resp->failed()) {
            throw new RuntimeException('Contabo create instance HTTP '.$resp->status().': '.Str::limit($resp->body(), 400));
        }

        $data = $resp->json('data.0') ?? null;
        $instanceId = $data['instanceId'] ?? null;
        if (is_int($instanceId)) {
            return $instanceId;
        }
        if (is_string($instanceId) && ctype_digit($instanceId)) {
            return (int) $instanceId;
        }

        throw new RuntimeException('Contabo create instance response missing instanceId.');
    }

    /**
     * @return array<string, mixed>
     */
    public function getInstance(int $instanceId): array
    {
        $resp = $this->http()->get($this->apiBase().'/v1/compute/instances/'.$instanceId);

        if ($resp->failed()) {
            throw new RuntimeException('Contabo get instance HTTP '.$resp->status().': '.Str::limit($resp->body(), 200));
        }

        return $resp->json('data.0') ?? [];
    }

    /**
     * Lightweight credential check for admin UI.
     *
     * @return array{ok: bool, detail: string}
     */
    public function health(): array
    {
        try {
            $resp = $this->http()->get($this->apiBase().'/v1/compute/instances', [
                'page' => 1,
                'size' => 1,
            ]);

            if ($resp->successful()) {
                return ['ok' => true, 'detail' => 'OK'];
            }

            return ['ok' => false, 'detail' => 'HTTP '.$resp->status().': '.Str::limit($resp->body(), 160)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }
}

