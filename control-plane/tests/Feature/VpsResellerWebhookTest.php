<?php

namespace Tests\Feature;

use App\Http\Controllers\StripeWebhookController;
use App\Jobs\ProvisionContaboVpsJob;
use App\Models\User;
use App\Models\VpsOrder;
use App\Services\Settings\SettingsStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VpsResellerWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_session_completed_marks_order_paid_and_dispatches_provisioning_job(): void
    {
        Queue::fake();

        /** @var SettingsStore $settings */
        $settings = app(SettingsStore::class);
        $settings->setMany(['vps_reseller.enabled' => 'true']);

        $user = User::factory()->create();

        $order = VpsOrder::create([
            'user_id' => $user->id,
            'team_id' => null,
            'provider' => VpsOrder::PROVIDER_CONTABO,
            'plan_code' => 'V92',
            'region' => 'EU',
            'term' => 'monthly',
            'ssh_public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIFakeFakeFakeFakeFakeFakeFakeFakeFakeFake user@test',
            'status' => VpsOrder::STATUS_PENDING_PAYMENT,
        ]);

        $payload = [
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_123',
                    'customer' => 'cus_123',
                    'subscription' => 'sub_123',
                    'payment_intent' => 'pi_123',
                    'metadata' => [
                        'vps_order_id' => (string) $order->id,
                        'user_id' => (string) $user->id,
                    ],
                ],
            ],
        ];

        $controller = app(StripeWebhookController::class);
        $controller->handleCheckoutSessionCompleted($payload);

        $order->refresh();
        $this->assertSame(VpsOrder::STATUS_PAID, $order->status);
        $this->assertSame('cus_123', $order->stripe_customer_id);
        $this->assertSame('sub_123', $order->stripe_subscription_id);
        $this->assertSame('pi_123', $order->stripe_payment_intent_id);
        $this->assertSame('cs_test_123', $order->stripe_checkout_session_id);

        Queue::assertPushed(ProvisionContaboVpsJob::class, function (ProvisionContaboVpsJob $job) use ($order) {
            return $job->orderId === $order->id;
        });
    }
}

