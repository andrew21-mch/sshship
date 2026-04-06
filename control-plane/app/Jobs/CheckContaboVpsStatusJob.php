<?php

namespace App\Jobs;

use App\Models\VpsOrder;
use App\Services\Contabo\ContaboClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class CheckContaboVpsStatusJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 25;
    public int $timeout = 60;

    public function __construct(public int $orderId) {}

    public function handle(ContaboClient $contabo): void
    {
        $order = VpsOrder::query()->find($this->orderId);
        if (! $order) {
            return;
        }

        if (in_array($order->status, [VpsOrder::STATUS_READY, VpsOrder::STATUS_FAILED, VpsOrder::STATUS_CANCELLED], true)) {
            return;
        }

        if (! $order->provider_instance_id || ! ctype_digit((string) $order->provider_instance_id)) {
            $order->forceFill([
                'status' => VpsOrder::STATUS_FAILED,
                'error_message' => 'Missing provider instance id.',
            ])->save();

            return;
        }

        try {
            $instance = $contabo->getInstance((int) $order->provider_instance_id);
            $status = (string) ($instance['status'] ?? '');

            $ip4 = $instance['ipConfig']['v4']['ip'] ?? null;
            $ip6 = $instance['ipConfig']['v6']['ip'] ?? null;

            if ($status === 'running' && is_string($ip4) && $ip4 !== '') {
                $order->forceFill([
                    'status' => VpsOrder::STATUS_READY,
                    'ipv4' => $ip4,
                    'ipv6' => is_string($ip6) && $ip6 !== '' ? $ip6 : null,
                    'error_message' => null,
                ])->save();

                Log::info('vps reseller: order ready', ['order_id' => $order->id, 'ipv4' => $ip4]);

                return;
            }

            if (in_array($status, ['error', 'product_not_available', 'verification_required'], true)) {
                $order->forceFill([
                    'status' => VpsOrder::STATUS_FAILED,
                    'error_message' => is_string($instance['errorMessage'] ?? null)
                        ? (string) $instance['errorMessage']
                        : ('Contabo status: '.$status),
                ])->save();

                return;
            }

            // Keep polling with backoff.
            $delay = min(600, 20 * max(1, $this->attempts()));
            self::dispatch($order->id)->delay(now()->addSeconds($delay));
        } catch (Throwable $e) {
            Log::warning('vps reseller: status poll failed', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);

            $delay = min(600, 30 * max(1, $this->attempts()));
            self::dispatch($order->id)->delay(now()->addSeconds($delay));

            // Don't fail the job hard on transient API issues.
        }
    }
}

