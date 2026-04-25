<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\BillingPayment;
use App\Models\FxRate;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Team;
use App\Services\Billing\BillingService;
use App\Services\Billing\ReceiptPdfRenderer;
use App\Services\Billing\TranzakClient;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;

class BillingController extends Controller
{
    /** plan.interval => stackpilot.billing config key (without prefix) */
    private const PRICE_CONFIG = [
        'starter.monthly'  => 'stripe_price_starter_monthly',
        'starter.yearly'   => 'stripe_price_starter_yearly',
        'pro.monthly'      => 'stripe_price_pro_monthly',
        'pro.yearly'       => 'stripe_price_pro_yearly',
        'business.monthly' => 'stripe_price_business_monthly',
        'business.yearly'  => 'stripe_price_business_yearly',
    ];
    public function index(Request $request)
    {
        $user  = $request->user();
        $owned = $user->ownedTeams()->orderBy('name')->get();
        $tid   = (int) $request->query('team', $owned->first()?->id ?? 0);
        $team  = $owned->firstWhere('id', $tid) ?? $owned->first();

        if (! $team) {
            return redirect()->route('teams.create')->with('error', 'Create a workspace before managing billing.');
        }

        $plans = Plan::query()
            ->with(['prices' => fn ($q) => $q->where('is_active', true)])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $fx = FxRate::query()
            ->where('base', 'USD')
            ->whereIn('quote', ['XAF', 'EUR', 'GBP'])
            ->get()
            ->keyBy('quote');

        return view('billing.index', [
            'user'          => $user,
            'billTeam'      => $team,
            'ownedTeams'    => $owned,
            'limits'        => PlanLimits::for($user),
            'billingLimits' => PlanLimits::forTeam($team),
            'subscription'  => null,
            'plans'         => $plans,
            'fx'            => $fx,
        ]);
    }

    public function payments(Request $request)
    {
        $user  = $request->user();
        $owned = $user->ownedTeams()->orderBy('name')->get();
        $tid   = (int) $request->query('team', $owned->first()?->id ?? 0);
        $team  = $owned->firstWhere('id', $tid) ?? $owned->first();

        if (! $team) {
            return redirect()->route('teams.create')->with('error', 'Create a workspace before viewing payments.');
        }

        $payments = BillingPayment::query()
            ->where('team_id', $team->id)
            ->orderByDesc('id')
            ->paginate(25);

        return view('billing.payments', [
            'billTeam'   => $team,
            'ownedTeams' => $owned,
            'payments'   => $payments,
        ]);
    }

    public function receipt(Request $request, BillingPayment $payment, ReceiptPdfRenderer $pdf)
    {
        $user = $request->user();
        abort_if(! $user, 403);

        $team = $user->ownedTeams()->where('id', $payment->team_id)->first();
        abort_if(! $team, 403);

        $filename = sprintf('sshship-receipt-%d.pdf', $payment->id);

        $rendered = $pdf->render($team, $payment);
        if (! ($rendered['ok'] ?? false) || ! is_string($rendered['pdf'] ?? null)) {
            // Fallback: render HTML with a helpful message (should only happen if dompdf not installed).
            $html = view('billing.receipt', [
                'team' => $team,
                'payment' => $payment,
                'pdfError' => $rendered['message'] ?? 'PDF renderer unavailable.',
            ])->render();

            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]);
        }

        $bytes = (string) $rendered['pdf'];

        return response()->streamDownload(
            static function () use ($bytes): void {
                echo $bytes;
            },
            $filename,
            ['Content-Type' => 'application/pdf']
        );
    }

    public function checkout(Request $request, Team $team, string $plan, string $interval = 'monthly')
    {
        abort_if($team->owner_id !== $request->user()->id, 403);

        if (! in_array($plan, PlanLimits::PLANS, true) || $plan === 'free') {
            return $this->checkoutError('Invalid plan.', $team);
        }
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return $this->checkoutError('Invalid interval.', $team);
        }

        $planRow = Plan::query()->where('code', $plan)->first();
        if (! $planRow) {
            return $this->checkoutError('Plan not found.', $team);
        }
        $price = PlanPrice::query()
            ->where('plan_id', $planRow->id)
            ->where('interval', $interval)
            ->where('is_active', true)
            ->first();
        if (! $price) {
            return $this->checkoutError('Plan price not configured.', $team);
        }

        $fxXaf = FxRate::query()->where('base', 'USD')->where('quote', 'XAF')->first();
        $rate = $fxXaf ? (float) $fxXaf->rate : 0.0;
        $usd = $price->usd_cents / 100;
        $xaf = $rate > 0 ? (int) round($usd * $rate) : 0;

        return view('billing.checkout', [
            'billTeam' => $team,
            'plan'     => $planRow,
            'price'    => $price,
            'usd'      => $usd,
            'xaf'      => $xaf,
            'interval' => $interval,
        ]);
    }

    /**
     * Pricing page shortcut: pick an owned workspace and go to checkout.
     */
    public function quickCheckout(Request $request, string $plan, string $interval = 'monthly')
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('register');
        }

        if (! in_array($plan, PlanLimits::PLANS, true) || $plan === 'free') {
            return redirect()->route('billing.index')->with('error', 'Invalid plan.');
        }
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return redirect()->route('billing.index')->with('error', 'Invalid interval.');
        }

        $team = $user->ownedTeams()->orderBy('name')->first();
        if (! $team) {
            return redirect()->route('teams.create')->with('error', 'Create a workspace before upgrading.');
        }

        return redirect()->route('billing.checkout', [$team, $plan, $interval]);
    }

    public function checkoutStart(Request $request, Team $team, string $plan, string $interval, BillingService $billing)
    {
        abort_if($team->owner_id !== $request->user()->id, 403);

        $data = $request->validate([
            'payment_method' => ['required', 'in:momo,card'],
            'mobile_wallet_number' => ['nullable', 'string', 'max:32'],
        ]);

        $planRow = Plan::query()->where('code', $plan)->firstOrFail();
        $price = PlanPrice::query()->where('plan_id', $planRow->id)->where('interval', $interval)->firstOrFail();

        if ($data['payment_method'] === 'card') {
            if (! config('cashier.secret')) {
                return $this->checkoutError('Card payments are not configured on this instance yet.', $team);
            }

            $amount = (int) $price->usd_cents; // USD cents
            if ($amount <= 0) {
                return $this->checkoutError('Invalid amount.', $team);
            }

            $stripe = Cashier::stripe();
            $session = $stripe->checkout->sessions->create([
                'mode' => 'payment',
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => $amount,
                        'product_data' => [
                            'name' => 'Deployer – ' . $planRow->name . ' (' . $interval . ')',
                        ],
                    ],
                ]],
                'metadata' => [
                    'team_id' => (string) $team->id,
                    'plan' => $plan,
                    'interval' => $interval,
                ],
                'success_url' => route('billing.success') . '?stripe_session_id={CHECKOUT_SESSION_ID}&team=' . $team->id,
                'cancel_url' => route('billing.index', ['team' => $team->id]),
            ]);

            return redirect()->away((string) ($session->url ?? route('billing.index', ['team' => $team->id])));
        }

        if (! isset($data['mobile_wallet_number']) || trim((string) $data['mobile_wallet_number']) === '') {
            return back()->withErrors(['mobile_wallet_number' => 'Mobile wallet number is required for Mobile Money.'])->withInput();
        }

        $fxXaf = FxRate::query()->where('base', 'USD')->where('quote', 'XAF')->first();
        $rate = $fxXaf ? (float) $fxXaf->rate : 0.0;
        if ($rate <= 0) {
            return $this->checkoutError('FX rates not available yet. Try again in a minute.', $team);
        }

        $usd = $price->usd_cents / 100;
        $amountXaf = (int) max(100, round($usd * $rate));

        $ref = 'team' . $team->id . '_' . $plan . '_' . $interval . '_' . Str::lower(Str::random(10));

        $payment = BillingPayment::query()->create([
            'team_id' => $team->id,
            'user_id' => $request->user()->id,
            'provider' => 'tranzak',
            'provider_reference' => $ref,
            'status' => 'initiated',
            'currency' => 'XAF',
            'amount_cents' => $amountXaf * 100,
            'plan_code' => $plan,
            'interval' => $interval,
            'payer_phone' => $data['mobile_wallet_number'],
        ]);

        $client = TranzakClient::fromConfig();
        $resp = $client->createMobileWalletCharge([
            'amount' => $amountXaf,
            'currencyCode' => 'XAF',
            'description' => 'Deployer plan: ' . $planRow->name . ' (' . $interval . ')',
            'mchTransactionRef' => $ref,
            'mobileWalletNumber' => $data['mobile_wallet_number'],
            'returnUrl' => route('billing.success', ['team' => $team->id, 'p' => $payment->id]),
            'callbackUrl' => url('/webhooks/tranzak'),
        ]);

        $requestId = (string) ($resp['data']['requestId'] ?? '');
        $status = strtoupper((string) ($resp['data']['status'] ?? ''));

        $payment->update([
            'provider_resource_id' => $requestId !== '' ? $requestId : $payment->provider_resource_id,
            'status' => $status === 'SUCCESSFUL' ? 'paid' : 'pending',
            'provider_payload' => $resp,
            'paid_at' => $status === 'SUCCESSFUL' ? now() : null,
        ]);

        if ($payment->status === 'paid') {
            $billing->applySuccessfulPayment($payment);
        }

        return redirect()->route('billing.success', ['team' => $team->id, 'p' => $payment->id]);
    }

    public function success(Request $request, BillingService $billing)
    {
        $sessionId = (string) $request->query('stripe_session_id', '');
        $teamId    = (int) $request->query('team', 0);
        $paymentId = (int) $request->query('p', 0);

        // If Stripe checkout success, sync plan immediately.
        if ($sessionId !== '' && $teamId > 0 && $request->user()) {
            $team = Team::query()->where('id', $teamId)->where('owner_id', $request->user()->id)->first();
            if ($team) {
                try {
                    $stripe  = Cashier::stripe();
                    $session = $stripe->checkout->sessions->retrieve($sessionId);
                    $paid = (string) ($session->payment_status ?? '') === 'paid';
                    $meta = (array) ($session->metadata ?? []);
                    $plan = (string) ($meta['plan'] ?? '');
                    $interval = (string) ($meta['interval'] ?? 'monthly');

                    if ($paid && in_array($plan, PlanLimits::PLANS, true) && $plan !== 'free') {
                        $tmp = new BillingPayment([
                            'team_id' => $team->id,
                            'user_id' => $request->user()->id,
                            'provider' => 'stripe',
                            'provider_resource_id' => $sessionId,
                            'status' => 'paid',
                            'currency' => 'USD',
                            'amount_cents' => (int) ($session->amount_total ?? 0),
                            'plan_code' => $plan,
                            'interval' => $interval,
                            'paid_at' => now(),
                        ]);
                        $billing->applySuccessfulPayment($tmp);
                    }
                } catch (\Throwable $e) {
                    // ignore; webhook/worker will still sync
                }
            }
        }

        $team = null;
        if ($teamId > 0 && $request->user()) {
            $team = Team::query()->where('id', $teamId)->where('owner_id', $request->user()->id)->first();
        }

        $payment = null;
        if ($paymentId > 0 && $teamId > 0) {
            $payment = BillingPayment::query()
                ->where('id', $paymentId)
                ->where('team_id', $teamId)
                ->first();
        }

        return view('billing.success', [
            'team' => $team,
            'payment' => $payment,
        ]);
    }

    public function portal(Request $request, Team $team)
    {
        return redirect()->route('billing.index', ['team' => $team->id]);
    }

    public function cancel(Request $request, Team $team)
    {
        return $this->portal($request, $team);
    }

    private function checkoutError(string $message, Team $team)
    {
        return redirect()->route('billing.index', ['team' => $team->id])->with('error', $message);
    }
}
