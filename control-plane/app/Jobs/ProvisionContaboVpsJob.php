<?php

namespace App\Jobs;

use App\Models\VpsOrder;
use App\Services\Contabo\ContaboClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use App\Jobs\CheckContaboVpsStatusJob;

class ProvisionContaboVpsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 120;

    public function __construct(public int $orderId) {}

    public function handle(ContaboClient $contabo): void
    {
        $order = VpsOrder::query()->find($this->orderId);
        if (! $order) {
            return;
        }

        if (! in_array($order->status, [VpsOrder::STATUS_PAID, VpsOrder::STATUS_PROVISIONING], true)) {
            return;
        }

        if ($order->status !== VpsOrder::STATUS_PROVISIONING) {
            $order->forceFill(['status' => VpsOrder::STATUS_PROVISIONING, 'error_message' => null])->save();
        }

        if ($order->provider_instance_id) {
            CheckContaboVpsStatusJob::dispatch($order->id)->delay(now()->addSeconds(20));

            return;
        }

        $imageId = trim((string) config('vps_reseller.contabo.default_image_id'));
        if ($imageId === '') {
            $order->forceFill([
                'status' => VpsOrder::STATUS_FAILED,
                'error_message' => 'CONTABO_DEFAULT_IMAGE_ID is not configured.',
            ])->save();

            return;
        }

        try {
            $secretName = 'sshship-order-'.$order->id.'-'.Str::random(6);
            $secretId = $contabo->createSshKeySecret($secretName, $order->ssh_public_key);

            $displayName = $order->hostname ?: ('sshship-'.$order->id);

            $instanceId = $contabo->createInstance([
                'imageId' => $imageId,
                'productId' => $order->plan_code,
                'region' => $order->region,
                'sshKeySecretIds' => [$secretId],
                'displayName' => $displayName,
                'period' => 1,
                'defaultUser' => (string) config('vps_reseller.contabo.default_user', 'root'),
            ]);

            $order->forceFill([
                'provider_instance_id' => (string) $instanceId,
                'status' => VpsOrder::STATUS_PROVISIONING,
                'error_message' => null,
            ])->save();

            CheckContaboVpsStatusJob::dispatch($order->id)->delay(now()->addSeconds(30));
        } catch (Throwable $e) {
            Log::warning('vps reseller: provision failed', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);

            $order->forceFill([
                'status' => VpsOrder::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ])->save();

            throw $e;
        }
    }
}

