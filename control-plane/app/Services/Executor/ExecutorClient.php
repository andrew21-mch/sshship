<?php

namespace App\Services\Executor;

use App\Models\Server;

use App\DataTransferObjects\DeployPayload;
use App\DataTransferObjects\MigratePayload;
use App\Services\Settings\SettingsStore;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use JsonException;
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

        $body = $this->encodeJsonBodyOrThrow($payload->toExecutorArray(), 'deploy');

        $response = $this->executorHttp($secret)
            ->timeout($timeout)
            ->connectTimeout(15)
            ->retry(2, 2000, throw: false)
            ->withBody($body, 'application/json')
            ->send('POST', $url);

        if ($response->failed()) {
            throw new RuntimeException(
                'Executor HTTP '.$response->status().': '.($response->body() ?: 'empty response')
            );
        }

        return $response->json() ?? [];
    }

    /**
     * @param  object  $payload  Must have toExecutorArray(): array
     */
    public function migrate(object $payload): array
    {
        $secret = $this->sharedSecret();
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('EXECUTOR_SHARED_SECRET is not configured.');
        }

        $url = $this->executorUrl().'/migrate';
        $timeout = config('executor.timeout_seconds');

        if (! method_exists($payload, 'toExecutorArray')) {
            throw new RuntimeException('Invalid migrate payload.');
        }

        $body = $this->encodeJsonBodyOrThrow($payload->toExecutorArray(), 'migrate');

        $response = $this->executorHttp($secret)
            ->timeout($timeout)
            ->connectTimeout(15)
            ->retry(1, 2000, throw: false)
            ->withBody($body, 'application/json')
            ->send('POST', $url);

        if ($response->failed()) {
            throw new RuntimeException(
                'Executor HTTP '.$response->status().': '.($response->body() ?: 'empty response')
            );
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed> $payload
     */
    private function encodeJsonBodyOrThrow(array $payload, string $context): string
    {
        try {
            return json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $paths = $this->nonUtf8Paths($payload);
            $hint = $paths !== []
                ? (' Non-UTF8 value at: '.implode(', ', array_slice($paths, 0, 8)).(count($paths) > 8 ? ', …' : ''))
                : '';

            throw new RuntimeException("Executor payload JSON encoding failed ({$context}): {$e->getMessage()}.".$hint, 0, $e);
        }
    }

    /**
     * @param  mixed $v
     * @return list<string>
     */
    private function nonUtf8Paths(mixed $v, string $path = '$'): array
    {
        $out = [];

        if (is_string($v)) {
            if (function_exists('mb_check_encoding') && ! mb_check_encoding($v, 'UTF-8')) {
                $out[] = $path;
            }
            return $out;
        }

        if (is_array($v)) {
            foreach ($v as $k => $child) {
                $kStr = is_int($k) ? (string) $k : (string) $k;
                $childPath = is_int($k)
                    ? "{$path}[{$kStr}]"
                    : "{$path}.{$kStr}";
                $out = array_merge($out, $this->nonUtf8Paths($child, $childPath));
            }
        }

        return $out;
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
            ->connectTimeout(5)
            ->post($this->executorUrl().'/exec', array_merge($sshParams, [
                'script' => $script,
                'timeout_seconds' => $timeoutSeconds,
            ]));

        if ($response->failed()) {
            return ['ok' => false, 'output' => '', 'message' => 'Executor HTTP '.$response->status()];
        }

        $json = $response->json() ?? ['ok' => false, 'output' => '', 'message' => 'Invalid response'];

        // First successful exec against an unpinned server: pin its host key (TOFU).
        if (($json['ok'] ?? false) === true && ! empty($json['host_key']) && empty($sshParams['ssh_known_hosts'])) {
            Server::query()
                ->where('host', $sshParams['host'] ?? '')
                ->where('port', (int) ($sshParams['port'] ?? 22))
                ->where('ssh_user', $sshParams['ssh_user'] ?? '')
                ->whereNull('ssh_known_hosts')
                ->get()
                ->each(fn (Server $s) => $s->pinObservedHostKey($json['host_key']));
        }
        unset($json['host_key']);

        return $json;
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
     * Live deploy log from the executor while a deployment runs.
     *
     * @return array{chunk: string, length: int, status: string}|null null when the executor has no log for it
     */
    public function liveLog(int $deploymentId, int $offset = 0): ?array
    {
        $secret = $this->sharedSecret();
        if ($secret === '') {
            return null;
        }
        try {
            $res = $this->executorHttp($secret)
                ->accept('text/plain')
                ->timeout(5)
                ->connectTimeout(2)
                ->get($this->executorUrl().'/logs/'.$deploymentId, ['offset' => max(0, $offset)]);
        } catch (\Throwable) {
            return null;
        }
        if (! $res->successful()) {
            return null;
        }

        return [
            'chunk' => $res->body(),
            'length' => (int) ($res->header('X-Log-Length') ?: strlen($res->body())),
            'status' => (string) ($res->header('X-Job-Status') ?: 'unknown'),
        ];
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
        $req = Http::asJson()->acceptJson()->withHeaders([
            'Authorization' => 'Bearer '.$sharedSecret,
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
