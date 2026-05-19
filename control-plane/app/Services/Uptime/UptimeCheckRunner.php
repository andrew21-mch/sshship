<?php

namespace App\Services\Uptime;

use App\Models\Server;
use App\Models\UptimeCheck;
use App\Services\ServerService;
use Illuminate\Support\Facades\Http;

/**
 * Executes a single uptime probe. When a check is attached to a managed server,
 * HTTP/TCP probes run on that server (same network path as the app). Otherwise
 * they run from the control plane.
 */
class UptimeCheckRunner
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    public function probe(UptimeCheck $check): array
    {
        $check->loadMissing('server');

        return match ($check->type) {
            UptimeCheck::TYPE_HTTP => $this->probeHttp($check),
            UptimeCheck::TYPE_TCP => $this->probeTcp($check),
            default => [
                'status' => 'down',
                'latency_ms' => 0,
                'http_status' => null,
                'error' => 'Unknown check type: '.$check->type,
            ],
        };
    }

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function probeHttp(UptimeCheck $check): array
    {
        $url = trim((string) $check->url);
        if ($url === '') {
            return $this->down(0, null, 'HTTP check missing URL');
        }

        if ($check->server_id && $check->server instanceof Server) {
            return $this->probeHttpOnServer($check, $check->server, $url);
        }

        return $this->probeHttpFromControlPlane($check, $url);
    }

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function probeHttpFromControlPlane(UptimeCheck $check, string $url): array
    {
        $expected = (int) ($check->expected_status ?: 200);
        $timeout = max(2, (int) $check->timeout_seconds);
        $started = microtime(true);

        try {
            $resp = Http::timeout($timeout)
                ->connectTimeout($timeout)
                ->withoutVerifying()
                ->get($url);

            $latencyMs = (int) round((microtime(true) - $started) * 1000);
            $httpStatus = $resp->status();

            if ($httpStatus !== $expected) {
                return $this->down($latencyMs, $httpStatus, 'Unexpected HTTP status '.$httpStatus.' (expected '.$expected.')');
            }

            return $this->up($latencyMs, $httpStatus);
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            return $this->down($latencyMs, null, $e->getMessage());
        }
    }

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function probeHttpOnServer(UptimeCheck $check, Server $server, string $url): array
    {
        $expected = (int) ($check->expected_status ?: 200);
        $timeout = max(2, (int) $check->timeout_seconds);
        $urlArg = escapeshellarg($url);

        $script = <<<BASH
set -euo pipefail
URL={$urlArg}
TIMEOUT={$timeout}
EXPECTED={$expected}
ERR_FILE=\$(mktemp)
trap 'rm -f "\$ERR_FILE"' EXIT
RESP=\$(curl -sS -o /dev/null -w '%{http_code} %{time_total}' --max-time "\$TIMEOUT" --connect-timeout "\$TIMEOUT" -k "\$URL" 2>"\$ERR_FILE" || true)
HTTP=\$(echo "\$RESP" | awk '{print \$1}')
TIME_SEC=\$(echo "\$RESP" | awk '{print \$2}')
if [ -z "\$HTTP" ] || [ "\$HTTP" = "000" ]; then
  HTTP=000
fi
if [ -z "\$TIME_SEC" ]; then
  TIME_SEC=0
fi
TIME_MS=\$(awk -v t="\$TIME_SEC" 'BEGIN { printf "%d", t * 1000 }')
ERR=\$(tr '\\n' ' ' < "\$ERR_FILE" | head -c 800)
if [ "\$HTTP" = "000" ] && [ -n "\$ERR" ]; then
  echo "SP_STATUS=down"
  echo "SP_HTTP=0"
  echo "SP_MS=\$TIME_MS"
  echo "SP_ERR=\$ERR"
  exit 0
fi
if [ "\$HTTP" -eq "\$EXPECTED" ] 2>/dev/null; then
  echo "SP_STATUS=up"
else
  echo "SP_STATUS=down"
fi
echo "SP_HTTP=\$HTTP"
echo "SP_MS=\$TIME_MS"
if [ "\$HTTP" != "\$EXPECTED" ]; then
  echo "SP_ERR=Unexpected HTTP status \$HTTP (expected \$EXPECTED)"
elif [ -n "\$ERR" ]; then
  echo "SP_ERR=\$ERR"
fi
BASH;

        $result = $this->servers->execScript($server, $script, $timeout + 15);

        return $this->parseMarkerOutput($result, $expected);
    }

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function probeTcp(UptimeCheck $check): array
    {
        $host = trim((string) $check->host);
        $port = (int) $check->port;
        if ($host === '' || $port <= 0) {
            return $this->down(0, null, 'TCP check missing host/port');
        }

        if ($check->server_id && $check->server instanceof Server) {
            return $this->probeTcpOnServer($check, $check->server, $host, $port);
        }

        return $this->probeTcpFromControlPlane($check, $host, $port);
    }

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function probeTcpFromControlPlane(UptimeCheck $check, string $host, int $port): array
    {
        $timeout = max(2, (int) $check->timeout_seconds);
        $started = microtime(true);
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
        $latencyMs = (int) round((microtime(true) - $started) * 1000);

        if ($fp) {
            fclose($fp);

            return $this->up($latencyMs, null);
        }

        $error = trim($errstr) !== '' ? $errstr : ('TCP connect failed (errno '.$errno.')');

        return $this->down($latencyMs, null, $error);
    }

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function probeTcpOnServer(UptimeCheck $check, Server $server, string $host, int $port): array
    {
        $timeout = max(2, (int) $check->timeout_seconds);
        $hostArg = escapeshellarg($host);

        $script = <<<BASH
set -euo pipefail
HOST={$hostArg}
PORT={$port}
TIMEOUT={$timeout}
START=\$(date +%s%N 2>/dev/null || echo 0)
if command -v nc >/dev/null 2>&1; then
  if nc -z -w "\$TIMEOUT" "\$HOST" "\$PORT" 2>/dev/null; then
    echo "SP_STATUS=up"
    END=\$(date +%s%N 2>/dev/null || echo 0)
    if [ "\$START" != "0" ] && [ "\$END" != "0" ]; then
      MS=\$(( (END - START) / 1000000 ))
    else
      MS=0
    fi
    echo "SP_MS=\$MS"
    echo "SP_HTTP=0"
    exit 0
  fi
fi
if timeout "\$TIMEOUT" bash -c "echo > /dev/tcp/\$HOST/\$PORT" 2>/dev/null; then
  echo "SP_STATUS=up"
  echo "SP_MS=0"
  echo "SP_HTTP=0"
  exit 0
fi
echo "SP_STATUS=down"
echo "SP_MS=0"
echo "SP_HTTP=0"
echo "SP_ERR=TCP connect to \$HOST:\$PORT failed from server"
BASH;

        $result = $this->servers->execScript($server, $script, $timeout + 15);

        return $this->parseMarkerOutput($result, null);
    }

    /**
     * @param  array{ok: bool, output?: string, message?: string}  $result
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function parseMarkerOutput(array $result, ?int $expectedHttp): array
    {
        if (! ($result['ok'] ?? false)) {
            return $this->down(0, null, $result['message'] ?? 'Remote check failed (executor/SSH error)');
        }

        $lines = preg_split("/\r\n|\r|\n/", (string) ($result['output'] ?? '')) ?: [];
        $markers = [];
        foreach ($lines as $line) {
            if (preg_match('/^SP_([A-Z_]+)=(.*)$/', trim($line), $m)) {
                $markers[$m[1]] = $m[2];
            }
        }

        $status = ($markers['STATUS'] ?? 'down') === 'up' ? 'up' : 'down';
        $latencyMs = max(0, (int) ($markers['MS'] ?? 0));
        $httpStatus = isset($markers['HTTP']) ? (int) $markers['HTTP'] : null;
        if ($httpStatus === 0) {
            $httpStatus = null;
        }
        $error = isset($markers['ERR']) && $markers['ERR'] !== '' ? $markers['ERR'] : null;

        if ($status === 'down' && $error === null && $expectedHttp !== null && $httpStatus !== null) {
            $error = 'Unexpected HTTP status '.$httpStatus.' (expected '.$expectedHttp.')';
        }

        return [
            'status' => $status,
            'latency_ms' => $latencyMs,
            'http_status' => $httpStatus,
            'error' => $error,
        ];
    }

    /**
     * @return array{status: 'up', latency_ms: int, http_status: ?int, error: null}
     */
    private function up(int $latencyMs, ?int $httpStatus): array
    {
        return [
            'status' => 'up',
            'latency_ms' => $latencyMs,
            'http_status' => $httpStatus,
            'error' => null,
        ];
    }

    /**
     * @return array{status: 'down', latency_ms: int, http_status: ?int, error: string}
     */
    private function down(int $latencyMs, ?int $httpStatus, string $error): array
    {
        return [
            'status' => 'down',
            'latency_ms' => $latencyMs,
            'http_status' => $httpStatus,
            'error' => $error,
        ];
    }
}
