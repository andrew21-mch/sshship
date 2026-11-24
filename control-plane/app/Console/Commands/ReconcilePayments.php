<?php

namespace App\Console\Commands;

use App\Models\BillingPayment;
use App\Services\Billing\BillingService;
use App\Services\Billing\Gateways\GatewayRegistry;
use Illuminate\Console\Command;

/**
 * Backstop for missed webhooks: polls every open payment's provider for its real status,
 * and expires payments that were never completed.
 */
class ReconcilePayments extends Command
{
    protected $signature = 'billing:reconcile {--limit=100} {--expire-hours=24}';
    protected $aliases = ['billing:tranzak-reconcile'];
    protected $description = 'Reconcile open payments (Tranzak, pawaPay, dLocal, Stripe) and activate plans.';

    public function handle(BillingService $billing, GatewayRegistry $gateways): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $expireHours = max(1, (int) $this->option('expire-hours'));

        $payments = BillingPayment::query()
            ->whereIn('status', [BillingPayment::STATUS_INITIATED, BillingPayment::STATUS_PENDING])
            ->where('created_at', '>=', now()->subDays(7))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $checked = 0;
        $changed = 0;
        foreach ($payments as $p) {
            $gateway = $gateways->get((string) $p->provider);
            if (! $gateway || ! $gateway->isConfigured()) {
                continue;
            }

            $before = $p->status;
            try {
                $billing->applyGatewayStatus($p, $gateway->fetchStatus($p));
                $checked++;
            } catch (\Throwable $e) {
                $this->warn("payment={$p->id} ({$p->provider}): ".$e->getMessage());
            }

            $p->refresh();
            if ($p->isOpen() && $p->created_at->lt(now()->subHours($expireHours))) {
                $billing->markFailed($p, 'Expired: payment was not completed within '.$expireHours.'h.');
                $p->refresh();
            }
            if ($p->status !== $before) {
                $changed++;
            }
        }

        // Payments older than the polling window are closed without another API call.
        BillingPayment::query()
            ->whereIn('status', [BillingPayment::STATUS_INITIATED, BillingPayment::STATUS_PENDING])
            ->where('created_at', '<', now()->subDays(7))
            ->update(['status' => BillingPayment::STATUS_FAILED, 'failure_reason' => 'Expired.']);

        $this->info("Reconciled. checked={$checked} changed={$changed} open={$payments->count()}");

        return self::SUCCESS;
    }
}
