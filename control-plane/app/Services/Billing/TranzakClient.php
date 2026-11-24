<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class TranzakClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $appId,
        private readonly string $appKey,
    ) {
    }

    public static function fromConfig(): self
    {
        $base = rtrim((string) config('stackpilot.billing.tranzak_base_url', ''), '/');
        if ($base === '' || str_contains($base, 'docs.developer.tranzak.me')) {
            // Old placeholder value pointed at the docs site; use the production API.
            $base = 'https://dsapi.tranzak.me';
        }

        return new self(
            $base,
            (string) config('stackpilot.billing.tranzak_app_id', ''),
            (string) config('stackpilot.billing.tranzak_api_key', ''),
        );
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)->acceptJson();
    }

    /**
     * @return array{token:string,expires_in:int}
     */
    public function token(): array
    {
        $cacheKey = 'tranzak.token.' . sha1($this->baseUrl . '|' . $this->appId);

        /** @var array{token:string,expires_in:int}|null $cached */
        $cached = Cache::get($cacheKey);
        if ($cached && ! empty($cached['token'])) {
            return $cached;
        }

        $res = $this->http()
            ->baseUrl($this->baseUrl)
            ->post('/auth/token', [
                'appId' => $this->appId,
                'appKey' => $this->appKey,
            ]);

        $json = $res->json() ?: [];
        if (! $res->ok() || ! ($json['success'] ?? false)) {
            $msg = (string) ($json['errorMsg'] ?? $res->body() ?? 'Tranzak token error');
            throw new \RuntimeException($msg);
        }

        $token = (string) ($json['data']['token'] ?? '');
        $expiresIn = (int) ($json['data']['expiresIn'] ?? 0);
        if ($token === '' || $expiresIn <= 0) {
            throw new \RuntimeException('Tranzak token response missing token/expiresIn.');
        }

        // Cache for ~75% of validity.
        $ttl = max(60, (int) floor($expiresIn * 0.75));
        $payload = ['token' => $token, 'expires_in' => $expiresIn];
        Cache::put($cacheKey, $payload, $ttl);

        return $payload;
    }

    private function authed(): PendingRequest
    {
        $t = $this->token();

        return $this->http()
            ->baseUrl($this->baseUrl)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $t['token'],
                'X-App-ID' => $this->appId,
            ]);
    }

    /**
     * Create a mobile wallet charge (MTN/Orange Cameroon).
     *
     * @return array<string,mixed> raw response json
     */
    public function createMobileWalletCharge(array $payload): array
    {
        $res = $this->authed()->post('/xp021/v1/request/create-mobile-wallet-charge', $payload);
        $json = $res->json() ?: [];
        if (! $res->ok() || ! ($json['success'] ?? false)) {
            $msg = (string) ($json['errorMsg'] ?? $res->body() ?? 'Tranzak charge error');
            throw new \RuntimeException($msg);
        }
        return $json;
    }

    /**
     * @return array<string,mixed> raw response json
     */
    public function requestDetails(string $requestId): array
    {
        $res = $this->authed()->get('/xp021/v1/request/details', [
            'requestId' => $requestId,
        ]);
        $json = $res->json() ?: [];
        if (! $res->ok() || ! ($json['success'] ?? false)) {
            $msg = (string) ($json['errorMsg'] ?? $res->body() ?? 'Tranzak request details error');
            throw new \RuntimeException($msg);
        }
        return $json;
    }
}

