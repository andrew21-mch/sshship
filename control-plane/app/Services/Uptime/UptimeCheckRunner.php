<?php

namespace App\Services\Uptime;

use App\Models\Server;
use App\Models\UptimeCheck;
use App\Services\ServerService;
use Illuminate\Support\Facades\Http;

/**
 * Executes a single uptime probe. When a check is attached to a managed server,
 * HTTP/TCP probes run on that server (same network path as the app). Otherwise
 * they run from the control plane. Dual vantage requires both paths to succeed.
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
            UptimeCheck::TYPE_HEARTBEAT => $this->probeHeartbeat($check),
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
    private function probeHeartbeat(UptimeCheck $check): array
    {
        $grace = max(30, (int) ($check->heartbeat_grace_seconds ?: max(60, (int) $check->interval_seconds * 2)));
        $last = $check->last_heartbeat_at;
        if (! $last) {
            return $this->down(0, null, 'No heartbeat received yet');
        }

        $age = $last->diffInSeconds(now());
        if ($age > $grace) {
            return $this->down(0, null, "Heartbeat overdue ({$age}s > {$grace}s grace)");
        }

        return $this->up((int) min(999999, $age * 1000), null);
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

        $vantage = $check->vantage ?: UptimeCheck::VANTAGE_AUTO;
        $hasServer = $check->server_id && $check->server instanceof Server;

        if ($vantage === UptimeCheck::VANTAGE_DUAL && $hasServer) {
            $cp = $this->probeHttpFromControlPlane($check, $url);
            $srv = $this->probeHttpOnServer($check, $check->server, $url);
            if ($cp['status'] === 'up' && $srv['status'] === 'up') {
                return $this->up(max($cp['latency_ms'], $srv['latency_ms']), $cp['http_status']);
            }

            $errors = array_filter([
                $cp['status'] === 'down' ? 'control-plane: '.($cp['error'] ?? 'down') : null,
                $srv['status'] === 'down' ? 'server: '.($srv['error'] ?? 'down') : null,
            ]);

            return $this->down(
                max($cp['latency_ms'], $srv['latency_ms']),
                $cp['http_status'] ?? $srv['http_status'],
                'Dual vantage failed — '.implode('; ', $errors)
            );
        }

        if ($vantage === UptimeCheck::VANTAGE_CONTROL_PLANE || (! $hasServer && $vantage !== UptimeCheck::VANTAGE_SERVER)) {
            return $this->probeHttpFromControlPlane($check, $url);
        }

        if ($hasServer && ($vantage === UptimeCheck::VANTAGE_SERVER || $vantage === UptimeCheck::VANTAGE_AUTO)) {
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
            $body = (string) $resp->body();

            if ($httpStatus !== $expected) {
                return $this->down($latencyMs, $httpStatus, 'Unexpected HTTP status '.$httpStatus.' (expected '.$expected.')');
            }

            $keywordError = $this->keywordError($check, $body);
            if ($keywordError) {
                return $this->down($latencyMs, $httpStatus, $keywordError);
            }

            $sslError = $this->sslError($check, $url);
            if ($sslError) {
                return $this->down($latencyMs, $httpStatus, $sslError);
            }

            return $this->up($latencyMs, $httpStatus);
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            return $this->down($latencyMs, null, $e->getMessage());
        }
    }

    private function keywordError(UptimeCheck $check, string $body): ?string
    {
        $keyword = trim((string) ($check->keyword ?? ''));
        if ($keyword === '') {
            return null;
        }

        $found = str_contains($body, $keyword);
        $mode = $check->keyword_mode === 'absent' ? 'absent' : 'contains';

        if ($mode === 'contains' && ! $found) {
            return 'Expected keyword not found in response body';
        }
        if ($mode === 'absent' && $found) {
            return 'Forbidden keyword present in response body';
        }

        return null;
    }

    private function sslError(UptimeCheck $check, string $url): ?string
    {
        if (! $check->check_ssl) {
            return null;
        }

        $parts = parse_url($url);
        $host = $parts['host'] ?? null;
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! $host || $scheme !== 'https') {
            return 'SSL check requires an https URL';
        }

        $port = (int) ($parts['port'] ?? 443);
        $warnDays = max(1, (int) ($check->ssl_warn_days ?: 14));
        $timeout = max(2, (int) $check->timeout_seconds);

        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
            ],
        ]);

        $client = @stream_socket_client(
            "ssl://{$host}:{$port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (! $client) {
            return 'SSL handshake failed: '.($errstr ?: "errno {$errno}");
        }

        $params = stream_context_get_params($client);
        fclose($client);
        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        if (! $cert) {
            return 'Could not read SSL certificate';
        }

        $parsed = openssl_x509_parse($cert);
        $validTo = isset($parsed['validTo_time_t']) ? (int) $parsed['validTo_time_t'] : 0;
        if ($validTo <= 0) {
            return 'Could not parse SSL certificate expiry';
        }

        $daysLeft = (int) floor(($validTo - time()) / 86400);
        if ($daysLeft < 0) {
            return 'SSL certificate expired '.abs($daysLeft).' day(s) ago';
        }
        if ($daysLeft <= $warnDays) {
            return "SSL certificate expires in {$daysLeft} day(s) (warn ≤ {$warnDays})";
        }

        return null;
    }

    /**
     * @return array{status: 'up'|'down', latency_ms: int, http_status: ?int, error: ?string}
     */
    private function probeHttpOnServer(UptimeCheck $check, Server $server, string $url): array
    {
        $expected = (int) ($check->expected_status ?: 200);
        $timeout = max(2, (int) $check->timeout_seconds);
        $urlArg = escapeshellarg($url);
        $keyword = trim((string) ($check->keyword ?? ''));
        $keywordMode = $check->keyword_mode === 'absent' ? 'absent' : 'contains';
        $keywordArg = escapeshellarg($keyword);
        $modeArg = escapeshellarg($keywordMode);

        $script = <<<BASH
set -euo pipefail
URL={$urlArg}
TIMEOUT={$timeout}
EXPECTED={$expected}
KEYWORD={$keywordArg}
KMODE={$modeArg}
ERR_FILE=\$(mktemp)
BODY_FILE=\$(mktemp)
trap 'rm -f "\$ERR_FILE" "\$BODY_FILE"' EXIT
RESP=\$(curl -sS -o "\$BODY_FILE" -w '%{http_code} %{time_total}' --max-time "\$TIMEOUT" --connect-timeout "\$TIMEOUT" -k "\$URL" 2>"\$ERR_FILE" || true)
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
  STATUS=up
else
  STATUS=down
fi
if [ -n "\$KEYWORD" ] && [ "\$STATUS" = "up" ]; then
  if grep -F -q -- "\$KEYWORD" "\$BODY_FILE"; then
    FOUND=1
  else
    FOUND=0
  fi
  if [ "\$KMODE" = "contains" ] && [ "\$FOUND" = "0" ]; then
    STATUS=down
    ERR="Expected keyword not found in response body"
  fi
  if [ "\$KMODE" = "absent" ] && [ "\$FOUND" = "1" ]; then
    STATUS=down
    ERR="Forbidden keyword present in response body"
  fi
fi
echo "SP_STATUS=\$STATUS"
echo "SP_HTTP=\$HTTP"
echo "SP_MS=\$TIME_MS"
if [ "\$STATUS" = "down" ]; then
  if [ -n "\$ERR" ]; then
    echo "SP_ERR=\$ERR"
  elif [ "\$HTTP" != "\$EXPECTED" ]; then
    echo "SP_ERR=Unexpected HTTP status \$HTTP (expected \$EXPECTED)"
  fi
fi
BASH;

        $result = $this->servers->execScript($server, $script, $timeout + 15);
        $parsed = $this->parseMarkerOutput($result, $expected);

        if ($parsed['status'] === 'up') {
            $sslError = $this->sslError($check, $url);
            if ($sslError) {
                return $this->down($parsed['latency_ms'], $parsed['http_status'], $sslError);
            }
        }

        return $parsed;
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

        $vantage = $check->vantage ?: UptimeCheck::VANTAGE_AUTO;
        $hasServer = $check->server_id && $check->server instanceof Server;

        if ($vantage === UptimeCheck::VANTAGE_DUAL && $hasServer) {
            $cp = $this->probeTcpFromControlPlane($check, $host, $port);
            $srv = $this->probeTcpOnServer($check, $check->server, $host, $port);
            if ($cp['status'] === 'up' && $srv['status'] === 'up') {
                return $this->up(max($cp['latency_ms'], $srv['latency_ms']), null);
            }

            $errors = array_filter([
                $cp['status'] === 'down' ? 'control-plane: '.($cp['error'] ?? 'down') : null,
                $srv['status'] === 'down' ? 'server: '.($srv['error'] ?? 'down') : null,
            ]);

            return $this->down(max($cp['latency_ms'], $srv['latency_ms']), null, 'Dual vantage failed — '.implode('; ', $errors));
        }

        if ($hasServer && ($vantage === UptimeCheck::VANTAGE_SERVER || $vantage === UptimeCheck::VANTAGE_AUTO)) {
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
