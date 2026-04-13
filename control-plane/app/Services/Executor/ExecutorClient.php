<?php

namespace App\Services\Executor;

use App\DataTransferObjects\DeployPayload;
use App\DataTransferObjects\MigratePayload;
use App\Services\Settings\SettingsStore;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class ExecutorClient
{
    public function __construct(
        private readonly SettingsStore $settings,
    ) {}

    private function executorUrl(): string
    {
        $fromDb = $this->settings->getString('executor.url', null);
        if (is_string($fromDb) && $fromDb !== '') {
            return rtrim($fromDb, '/');
        }

        return rtrim((string) config('executor.url'), '/');
    }

    public function baseUrl(): string
    {
        return $this->executorUrl();
    }

    public function secret(): string
    {
        return $this->sharedSecret();
    }

    private function sharedSecret(): string
    {
        $fromDb = $this->settings->getString('executor.shared_secret', null);
        if (is_string($fromDb) && $fromDb !== '') {
            return $fromDb;
        }

        return (string) config('executor.shared_secret');
    }

    private function execEnabled(): bool
    {
        // Default to config (env) behavior when unset; DB override applies immediately.
        $fromDb = $this->settings->getString('executor.exec_enabled', null);
        if (is_string($fromDb)) {
            return $this->settings->getBool('executor.exec_enabled', true);
        }

        return (bool) config('executor.exec_enabled');
    }

    public function deploy(DeployPayload $payload): array
    {
        $secret = $this->sharedSecret();
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('EXECUTOR_SHARED_SECRET is not configured.');
        }

        $url = $this->executorUrl().'/deploy';
        $timeout = config('executor.timeout_seconds');

        $response = $this->executorHttp($secret)
            ->timeout($timeout)
            ->connectTimeout(15)
            ->retry(2, 2000, throw: false)
            ->post($url, $payload->toExecutorArray());

        if ($response->failed()) {
            throw new RuntimeException(
                'Executor HTTP '.$response->status().': '.($response->body() ?: 'empty response')
            );
        }

        return $response->json() ?? [];
    }

    public function migrate(MigratePayload $payload): array
    {
        $secret = $this->sharedSecret();
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('EXECUTOR_SHARED_SECRET is not configured.');
        }

        $url = $this->executorUrl().'/migrate';
        $timeout = config('executor.timeout_seconds');

        $response = $this->executorHttp($secret)
            ->timeout($timeout)
            ->connectTimeout(15)
            ->retry(1, 2000, throw: false)
            ->post($url, $payload->toExecutorArray());

        if ($response->failed()) {
            throw new RuntimeException(
                'Executor HTTP '.$response->status().': '.($response->body() ?: 'empty response')
            );
        }

        return $response->json() ?? [];
    }

    /**
     * Run an arbitrary bash script on a remote server via the executor's /exec endpoint.
     *
     * @return array{ok: bool, output: string, message?: string}
     */
    public function exec(array $sshParams, string $script, int $timeoutSeconds = 60): array
    {
        if (! $this->execEnabled()) {
            return [
                'ok' => false,
                'output' => '',
                'message' => 'Executor exec is disabled (EXECUTOR_EXEC_ENABLED=false).',
            ];
        }

        $secret = $this->sharedSecret();
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('EXECUTOR_SHARED_SECRET is not configured.');
        }

        $response = $this->executorHttp($secret)
            ->timeout($timeoutSeconds)
            ->connectTimeout(10)
            ->post($this->executorUrl().'/exec', array_merge($sshParams, ['script' => $script]));

        if ($response->failed()) {
            return ['ok' => false, 'output' => '', 'message' => 'Executor HTTP '.$response->status()];
        }

        return $response->json() ?? ['ok' => false, 'output' => '', 'message' => 'Invalid response'];
    }

    /**
     * @return array{ok: bool, message?: string}
     */
    public function sshTest(array $payload): array
    {
        $secret = $this->sharedSecret();
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('EXECUTOR_SHARED_SECRET is not configured.');
        }

        $url = $this->executorUrl().'/ssh-test';
        $response = $this->executorHttp($secret)
            ->timeout(30)
            ->connectTimeout(10)
            ->post($url, $payload);

        if ($response->failed()) {
            return [
                'ok' => false,
                'message' => $response->body() ?: 'Executor request failed.',
            ];
        }

        return $response->json() ?? ['ok' => false, 'message' => 'Invalid executor response.'];
    }

    /**
     * GET /health on the executor (no auth — use only on a private bind address).
     *
     * @return array{ok: bool, detail: string}
     */
    public function health(): array
    {
        $base = $this->executorUrl();
        if ($base === '') {
            return ['ok' => false, 'detail' => 'EXECUTOR_URL is empty'];
        }

        try {
            $req = Http::timeout(3)->connectTimeout(2);
            $req = $this->applyTlsOptions($req);
            $response = $req->get($base.'/health');
            if ($response->successful()) {
                return ['ok' => true, 'detail' => trim($response->body()) ?: 'HTTP '.$response->status()];
            }

            return ['ok' => false, 'detail' => 'HTTP '.$response->status().': '.Str::limit($response->body(), 120)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    private function executorHttp(string $sharedSecret): PendingRequest
    {
        $req = Http::withHeaders([
            'Authorization' => 'Bearer '.$sharedSecret,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ]);

        return $this->applyTlsOptions($req);
    }

    private function applyTlsOptions(PendingRequest $req): PendingRequest
    {
        $opts = [];

        $cert = config('executor.tls_client_cert_path');
        $key = config('executor.tls_client_key_path');
        if (is_string($cert) && $cert !== '' && is_string($key) && $key !== '') {
            $pass = config('executor.tls_client_key_passphrase');
            $opts['cert'] = (is_string($pass) && $pass !== '')
                ? [$cert, $key, $pass]
                : [$cert, $key];
        }

        $ca = config('executor.tls_ca_path');
        if (is_string($ca) && $ca !== '') {
            $opts['verify'] = $ca;
        } elseif (config('executor.tls_verify') === false) {
            $opts['verify'] = false;
        }

        return $opts === [] ? $req : $req->withOptions($opts);
    }
}
