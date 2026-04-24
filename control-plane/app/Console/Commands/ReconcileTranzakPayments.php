<?php

namespace App\Console\Commands;

use App\Models\BillingPayment;
use App\Services\Billing\BillingService;
use App\Services\Billing\TranzakClient;
use Illuminate\Console\Command;

class ReconcileTranzakPayments extends Command
{
    protected $signature = 'billing:tranzak-reconcile {--limit=50}';
    protected $description = 'Reconcile pending Tranzak payments and activate plans.';

    public function handle(BillingService $billing): int
    {
        $limit = (int) $this->option('limit');
        $limit = max(1, min(500, $limit));

        $client = TranzakClient::fromConfig();

        $payments = BillingPayment::query()
            ->where('provider', 'tranzak')
            ->whereIn('status', ['initiated', 'pending'])
            ->whereNotNull('provider_resource_id')
            ->latest('id')
            ->limit($limit)
            ->get();

        $updated = 0;
        /** @var BillingPayment $p */
        foreach ($payments as $p) {
            $rid = (string) $p->provider_resource_id;
            if ($rid === '') {
                continue;
            }

            try {
                $resp = $client->requestDetails($rid);
            } catch (\Throwable $e) {
                $this->warn("requestId={$rid}: " . $e->getMessage());
                continue;
            }

            $data = $resp['data'] ?? null;
            if (! is_array($data)) {
                continue;
            }

            $status = strtoupper((string) ($data['status'] ?? ''));
            $p->provider_payload = $resp;

            if (in_array($status, ['SUCCESSFUL', 'SUCCESS'], true)) {
                if ($p->status !== 'paid') {
                    $p->status = 'paid';
                    $p->paid_at = \Illuminate\Support\Carbon::now();
                    $p->save();
                    $billing->applySuccessfulPayment($p);
                    $updated++;
                }
            } elseif (in_array($status, ['FAILED', 'CANCELLED', 'CANCELED', 'VOIDED', 'EXPIRED'], true)) {
                if ($p->status !== 'paid') {
                    $p->status = 'failed';
                    $p->save();
                    $updated++;
                }
            } else {
                if ($p->status === 'initiated') {
                    $p->status = 'pending';
                    $p->save();
                    $updated++;
                } else {
                    $p->save();
                }
            }
        }

        $this->info("Reconciled. Updated={$updated}, Checked=" . $payments->count());
        return self::SUCCESS;
    }
}

