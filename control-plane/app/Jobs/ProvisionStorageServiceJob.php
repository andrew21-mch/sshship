<?php

namespace App\Jobs;

use App\Models\StorageService;
use App\Services\ServerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProvisionStorageServiceJob implements ShouldQueue
{
    use Queueable;

    public int $tries   = 2;
    public int $timeout = 300;

    public function __construct(public int $storageServiceId) {}

    public function handle(ServerService $serverService): void
    {
        $service = StorageService::query()->with('server')->find($this->storageServiceId);

        if (! $service || ! $service->server) {
            return;
        }

        if (! in_array($service->status, [StorageService::STATUS_PENDING, StorageService::STATUS_ERROR], true)) {
            return;
        }

        $service->forceFill([
            'status'           => StorageService::STATUS_PROVISIONING,
            'provision_output' => null,
        ])->save();

        $script = $this->buildInstallScript($service);

        try {
            $result = $serverService->execScript($service->server, $script, timeoutSeconds: 240);
            $output = trim($result['output'] ?? '');

            if ($result['ok']) {
                $service->forceFill([
                    'status'           => StorageService::STATUS_ACTIVE,
                    'endpoint_url'     => 'http://' . $service->server->host . ':' . $service->port,
                    'provision_output' => substr($output, -4000),
                    'provisioned_at'   => now(),
                ])->save();
            } else {
                $service->forceFill([
                    'status'           => StorageService::STATUS_ERROR,
                    'provision_output' => substr($output, -4000),
                ])->save();
            }
        } catch (\Throwable $e) {
            Log::warning('storage service provisioning failed', [
                'storage_service_id' => $service->id,
                'error'              => $e->getMessage(),
            ]);

            $service->forceFill([
                'status'           => StorageService::STATUS_ERROR,
                'provision_output' => $e->getMessage(),
            ])->save();

            throw $e;
        }
    }

    private function buildInstallScript(StorageService $service): string
    {
        $port        = (int) $service->port;
        $consolePort = (int) $service->console_port;
        $dataPath    = escapeshellarg($service->data_path);
        $accessKey   = $service->access_key;
        $secretKey   = $service->secret_key;

        // Escape credentials for shell assignment (single-quote safe)
        $accessKeyEsc = str_replace("'", "'\\''", $accessKey);
        $secretKeyEsc = str_replace("'", "'\\''", $secretKey);

        return <<<BASH
set -euo pipefail

echo "[1/6] Detecting architecture..."
ARCH=\$(uname -m)
case "\$ARCH" in
  x86_64)  MINIO_ARCH="amd64" ;;
  aarch64) MINIO_ARCH="arm64" ;;
  *)       echo "Unsupported architecture: \$ARCH"; exit 1 ;;
esac

echo "[2/6] Downloading MinIO binary..."
curl -fsSL "https://dl.min.io/server/minio/release/linux-\${MINIO_ARCH}/minio" -o /usr/local/bin/minio
chmod +x /usr/local/bin/minio
minio --version

echo "[3/6] Creating data directory and config..."
mkdir -p {$dataPath}

cat > /etc/default/minio <<'ENV'
MINIO_ROOT_USER='{$accessKeyEsc}'
MINIO_ROOT_PASSWORD='{$secretKeyEsc}'
MINIO_VOLUMES="{$service->data_path}"
MINIO_OPTS="--address :{$port} --console-address :{$consolePort}"
ENV

echo "[4/6] Installing MinIO as a systemd service..."
curl -fsSL https://raw.githubusercontent.com/minio/minio-service/master/linux-systemd/minio.service -o /etc/systemd/system/minio.service 2>/dev/null || \
cat > /etc/systemd/system/minio.service <<'UNIT'
[Unit]
Description=MinIO Object Storage
Documentation=https://docs.min.io
Wants=network-online.target
After=network-online.target
AssertFileIsExecutable=/usr/local/bin/minio

[Service]
WorkingDirectory=/usr/local
User=root
Group=root
EnvironmentFile=/etc/default/minio
ExecStartPre=/bin/bash -c "if [ -z \"\${MINIO_VOLUMES}\" ]; then echo 'Variable MINIO_VOLUMES not set'; exit 1; fi"
ExecStart=/usr/local/bin/minio server \$MINIO_OPTS \$MINIO_VOLUMES
Restart=always
LimitNOFILE=65536
TasksMax=infinity
TimeoutStopSec=infinity
SendSIGKILL=no

[Install]
WantedBy=multi-user.target
UNIT

echo "[5/6] Enabling and starting MinIO service..."
systemctl daemon-reload
systemctl enable minio
systemctl restart minio
sleep 3

echo "[6/6] Verifying MinIO is running..."
if systemctl is-active --quiet minio; then
    echo "MinIO is running on port {$port}"
    echo "STATUS=ok"
else
    echo "MinIO failed to start"
    journalctl -u minio -n 30 --no-pager
    exit 1
fi
BASH;
    }
}
