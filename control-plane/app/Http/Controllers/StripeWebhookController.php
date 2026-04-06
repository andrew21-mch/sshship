<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\StripePlanMapper;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;

class StripeWebhookController extends CashierWebhookController
{
    public function handleCustomerSubscriptionCreated(array $payload): \Symfony\Component\HttpFoundation\Response
    {
        $this->syncPlan($payload);

        return parent::handleCustomerSubscriptionCreated($payload);
    }

    public function handleCustomerSubscriptionUpdated(array $payload): \Symfony\Component\HttpFoundation\Response
    {
        $this->syncPlan($payload);

        return parent::handleCustomerSubscriptionUpdated($payload);
    }

    public function handleCustomerSubscriptionDeleted(array $payload): \Symfony\Component\HttpFoundation\Response
    {
        $stripeId = $payload['data']['object']['customer'] ?? null;
        if ($stripeId) {
            $team = Team::where('stripe_id', $stripeId)->first();
            if ($team) {
                $team->update(['plan' => 'free', 'plan_expires_at' => null]);
                Log::info('StackPilot: team plan → free', ['team_id' => $team->id]);
            }
        }

        return parent::handleCustomerSubscriptionDeleted($payload);
    }

    private function syncPlan(array $payload): void
    {
        $data     = $payload['data']['object'] ?? [];
        $stripeId = $data['customer'] ?? null;
        $status   = $data['status'] ?? '';
        $priceId  = $data['items']['data'][0]['price']['id'] ?? null;
        if (! $stripeId || ! $priceId) {
            return;
        }
        if (! in_array($status, ['active', 'trialing'], true)) {
            return;
        }

        $plan = StripePlanMapper::planFromPriceId($priceId);
        if (! $plan) {
            Log::warning('StackPilot: unknown Stripe price', ['price_id' => $priceId]);

            return;
        }

        $team = Team::where('stripe_id', $stripeId)->first();
        if (! $team && ! empty($data['metadata']['team_id'])) {
            $team = Team::find($data['metadata']['team_id']);
            if ($team && ! $team->stripe_id) {
                $team->forceFill(['stripe_id' => $stripeId])->save();
            }
        }
        if (! $team) {
            return;
        }

        $expiresAt = ! empty($data['current_period_end'])
            ? \Carbon\Carbon::createFromTimestamp($data['current_period_end'])
            : null;
        $team->update(['plan' => $plan, 'plan_expires_at' => $expiresAt]);
        Log::info('StackPilot: team plan synced (webhook)', ['team_id' => $team->id, 'plan' => $plan]);
    }
}
