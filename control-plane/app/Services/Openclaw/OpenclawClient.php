<?php

namespace App\Services\Openclaw;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class OpenclawClient
{
    private function baseUrl(): string
    {
        return rtrim((string) config('openclaw.base_url', ''), '/');
    }

    private function secret(): string
    {
        return (string) config('openclaw.shared_secret', '');
    }

    private function http(): PendingRequest
    {
        $req = Http::withHeaders([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'sshship/OpenclawClient',
            'X-Request-Id' => (string) Str::uuid(),
        ])->timeout((int) config('openclaw.timeout_seconds', 10))->connectTimeout(5);

        $secret = $this->secret();
        if ($secret !== '') {
            $req = $req->withToken($secret);
        }

        return $req;
    }

    /**
     * @return array{ok: bool, detail: string}
     */
    public function health(): array
    {
        $base = $this->baseUrl();
        if ($base === '') {
            return ['ok' => false, 'detail' => 'OPENCLAW_BASE_URL is empty'];
        }

        try {
            $resp = $this->http()->get($base.'/health');
            if ($resp->successful()) {
                return ['ok' => true, 'detail' => trim($resp->body()) ?: 'OK'];
            }

            return ['ok' => false, 'detail' => 'HTTP '.$resp->status().': '.Str::limit($resp->body(), 160)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    /**
     * Send an event to OpenClaw.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, detail: string}
     */
    public function sendEvent(string $type, array $payload): array
    {
        $base = $this->baseUrl();
        if ($base === '') {
            return ['ok' => false, 'detail' => 'OPENCLAW_BASE_URL is empty'];
        }

        try {
            $resp = $this->http()->post($base.'/webhooks/sshship', [
                'type' => $type,
                'payload' => $payload,
            ]);

            if ($resp->successful()) {
                return ['ok' => true, 'detail' => 'OK'];
            }

            return ['ok' => false, 'detail' => 'HTTP '.$resp->status().': '.Str::limit($resp->body(), 200)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }
}

