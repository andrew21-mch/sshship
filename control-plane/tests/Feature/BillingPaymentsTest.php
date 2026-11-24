<?php

namespace Tests\Feature;

use App\Models\BillingPayment;
use App\Models\FxRate;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Team;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\GatewayStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class BillingPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        config([
            'stackpilot.billing.tranzak_base_url' => 'https://tranzak.test',
            'stackpilot.billing.tranzak_app_id' => 'app',
            'stackpilot.billing.tranzak_api_key' => 'key',
            'stackpilot.billing.tranzak_webhook_auth_key' => 'hook-secret',
            'stackpilot.billing.pawapay_base_url' => 'https://pawapay.test',
            'stackpilot.billing.pawapay_api_token' => 'pp-token',
            'cashier.secret' => null,
        ]);

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->team = Team::query()->create([
            'owner_id' => $this->owner->id,
            'name' => 'Acme',
            'slug' => 'acme-'.Str::random(5),
            'plan' => 'free',
        ]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

        $plan = Plan::query()->create(['code' => 'starter', 'name' => 'Starter', 'is_active' => true, 'sort_order' => 10]);
        PlanPrice::query()->create(['plan_id' => $plan->id, 'interval' => 'monthly', 'usd_cents' => 500, 'is_active' => true]);

        Http::preventStrayRequests();
        Http::fake([
            'tranzak.test/auth/token' => Http::response(['success' => true, 'data' => ['token' => 't', 'expiresIn' => 3600]]),
        ]);
    }

    private function payment(array $attrs = []): BillingPayment
    {
        return BillingPayment::query()->create(array_merge([
            'team_id' => $this->team->id,
            'user_id' => $this->owner->id,
            'provider' => 'tranzak',
            'provider_reference' => 'ssh_'.Str::random(12),
            'provider_resource_id' => 'REQ'.Str::random(8),
            'status' => 'pending',
            'currency' => 'XAF',
            'amount_cents' => 300000,
            'plan_code' => 'starter',
            'interval' => 'monthly',
            'country' => 'CM',
        ], $attrs));
    }

    private function fakeTranzakDetails(BillingPayment $p, string $status, int $amount = 3000, string $currency = 'XAF'): void
    {
        Http::fake([
            'tranzak.test/xp021/v1/request/details*' => Http::response(['success' => true, 'data' => [
                'requestId' => $p->provider_resource_id,
                'mchTransactionRef' => $p->provider_reference,
                'status' => $status,
                'amount' => $amount,
                'currencyCode' => $currency,
            ]]),
        ]);
    }

    public function test_mark_paid_is_idempotent(): void
    {
        $p = $this->payment();
        $billing = app(BillingService::class);

        $this->assertTrue($billing->markPaid($p));
        $expiry = $this->team->fresh()->plan_expires_at;
        $this->assertFalse($billing->markPaid($p));
        $this->assertFalse($billing->markPaid(BillingPayment::find($p->id)));

        $this->assertSame('starter', $this->team->fresh()->plan);
        $this->assertTrue($expiry->equalTo($this->team->fresh()->plan_expires_at));
        $this->assertEqualsWithDelta(now()->addMonth()->timestamp, $expiry->timestamp, 5);
    }

    public function test_tranzak_webhook_is_not_blocked_by_csrf_and_requires_auth_key(): void
    {
        $this->post('/webhooks/tranzak', ['eventType' => 'REQUEST.COMPLETED'])->assertStatus(401);

        config(['stackpilot.billing.tranzak_webhook_auth_key' => '']);
        $this->post('/webhooks/tranzak', ['authKey' => '', 'eventType' => 'REQUEST.COMPLETED'])->assertStatus(401);
    }

    public function test_forged_successful_webhook_does_not_grant_plan_when_provider_says_pending(): void
    {
        $p = $this->payment();
        $this->fakeTranzakDetails($p, 'PENDING');

        $this->post('/webhooks/tranzak', [
            'authKey' => 'hook-secret',
            'eventType' => 'REQUEST.COMPLETED',
            'resourceId' => $p->provider_resource_id,
            'resource' => ['status' => 'SUCCESSFUL', 'mchTransactionRef' => $p->provider_reference],
        ])->assertOk();

        $this->assertSame('pending', $p->fresh()->status);
        $this->assertSame('free', $this->team->fresh()->plan);
    }

    public function test_repeated_webhooks_extend_plan_once(): void
    {
        $p = $this->payment();
        $this->fakeTranzakDetails($p, 'SUCCESSFUL');

        $body = [
            'authKey' => 'hook-secret',
            'eventType' => 'REQUEST.COMPLETED',
            'resourceId' => $p->provider_resource_id,
            'resource' => ['mchTransactionRef' => $p->provider_reference],
        ];
        $this->post('/webhooks/tranzak', $body)->assertOk();
        $expiry = $this->team->fresh()->plan_expires_at;
        $this->post('/webhooks/tranzak', $body)->assertOk();
        $this->artisan('billing:reconcile')->assertSuccessful();

        $this->assertSame('paid', $p->fresh()->status);
        $this->assertNotNull($p->fresh()->plan_applied_at);
        $this->assertTrue($expiry->equalTo($this->team->fresh()->plan_expires_at));
    }

    public function test_underpaid_amount_is_rejected(): void
    {
        $p = $this->payment();
        $this->fakeTranzakDetails($p, 'SUCCESSFUL', 100);

        $this->artisan('billing:reconcile')->assertSuccessful();

        $this->assertSame('failed', $p->fresh()->status);
        $this->assertSame('free', $this->team->fresh()->plan);
    }

    public function test_success_page_refresh_does_not_extend_twice(): void
    {
        $p = $this->payment();
        $this->fakeTranzakDetails($p, 'SUCCESSFUL');

        $url = route('billing.success', ['team' => $this->team->id, 'p' => $p->id]);
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('all set');
        $expiry = $this->team->fresh()->plan_expires_at;
        $this->actingAs($this->owner)->get($url)->assertOk();
        $this->actingAs($this->owner)->get($url)->assertOk();

        $this->assertTrue($expiry->equalTo($this->team->fresh()->plan_expires_at));
    }

    public function test_gateway_error_marks_payment_failed_and_shows_message(): void
    {
        Http::fake([
            'tranzak.test/xp021/v1/request/create-mobile-wallet-charge' => Http::response(['success' => false, 'errorMsg' => 'boom'], 500),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout.start', [$this->team, 'starter', 'monthly']), [
                'country' => 'CM',
                'gateway' => 'tranzak',
                'mobile_wallet_number' => '6 80 00 00 00',
            ])
            ->assertRedirect(route('billing.index', ['team' => $this->team->id]))
            ->assertSessionHas('error');

        $p = BillingPayment::query()->latest('id')->first();
        $this->assertSame('failed', $p->status);
        $this->assertSame('237680000000', $p->payer_phone);
        $this->assertSame(300000, $p->amount_cents); // fixed 3,000 XAF price, not live FX
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->from(route('billing.checkout', [$this->team, 'starter', 'monthly']))
            ->post(route('billing.checkout.start', [$this->team, 'starter', 'monthly']), [
                'country' => 'CM',
                'gateway' => 'tranzak',
                'mobile_wallet_number' => '12345',
            ])
            ->assertSessionHasErrors('mobile_wallet_number');

        $this->assertSame(0, BillingPayment::query()->count());
    }

    public function test_pawapay_checkout_redirects_to_payment_page_and_webhook_completes(): void
    {
        FxRate::query()->create(['base' => 'USD', 'quote' => 'KES', 'rate' => 129.5, 'fetched_at' => now()]);
        Http::fake([
            'pawapay.test/v2/paymentpage' => Http::response(['redirectUrl' => 'https://paywith.pawapay.io/?token=abc']),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout.start', [$this->team, 'starter', 'monthly']), [
                'country' => 'KE',
                'gateway' => 'pawapay',
            ])
            ->assertRedirect('https://paywith.pawapay.io/?token=abc');

        $p = BillingPayment::query()->latest('id')->first();
        $this->assertSame('pawapay', $p->provider);
        $this->assertSame('KES', $p->currency);
        $this->assertSame(65000, $p->amount_cents); // 5 × 129.5 = 647.5 → rounded up to 650 KES
        $this->assertTrue(Str::isUuid($p->provider_reference));

        Http::assertSent(fn ($r) => str_contains($r->url(), '/v2/paymentpage')
            && $r['country'] === 'KEN'
            && $r['amountDetails']['amount'] === '650'
            && $r['amountDetails']['currency'] === 'KES');

        Http::fake([
            'pawapay.test/v2/deposits/*' => Http::response(['status' => 'FOUND', 'data' => [
                'depositId' => $p->provider_reference,
                'status' => 'COMPLETED',
                'amount' => '650.00',
                'currency' => 'KES',
            ]]),
        ]);
        $this->postJson('/webhooks/pawapay', ['depositId' => $p->provider_reference, 'status' => 'COMPLETED'])->assertOk();

        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('starter', $this->team->fresh()->plan);
    }

    public function test_stale_fx_blocks_local_charge_without_fixed_price(): void
    {
        FxRate::query()->create(['base' => 'USD', 'quote' => 'KES', 'rate' => 129.5, 'fetched_at' => now()->subDays(10)]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout.start', [$this->team, 'starter', 'monthly']), [
                'country' => 'KE',
                'gateway' => 'pawapay',
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, BillingPayment::query()->count());
    }

    public function test_unconfigured_gateway_is_not_offered(): void
    {
        config(['stackpilot.billing.dlocal_login' => '']);

        $this->actingAs($this->owner)
            ->get(route('billing.checkout', [$this->team, 'starter', 'monthly', 'country' => 'NG']))
            ->assertOk()
            ->assertDontSee('value="dlocal"', false)
            ->assertSee('value="pawapay"', false);
    }

    public function test_abandoned_payments_expire(): void
    {
        $p = $this->payment(['provider' => 'pawapay', 'provider_reference' => (string) Str::uuid()]);
        $p->forceFill(['created_at' => now()->subHours(30)])->save();
        Http::fake(['pawapay.test/v2/deposits/*' => Http::response(['status' => 'NOT_FOUND'])]);

        $this->artisan('billing:reconcile')->assertSuccessful();

        $this->assertSame('failed', $p->fresh()->status);
    }

    public function test_gateway_status_amount_check(): void
    {
        $p = $this->payment();
        $this->assertTrue((new GatewayStatus('paid', 300000, 'XAF'))->matchesAmount($p));
        $this->assertFalse((new GatewayStatus('paid', 300000, 'XOF'))->matchesAmount($p));
        $this->assertFalse((new GatewayStatus('paid', 299900, 'XAF'))->matchesAmount($p));
    }
}
