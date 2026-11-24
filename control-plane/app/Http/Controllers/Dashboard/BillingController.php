<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\BillingPayment;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Team;
use App\Services\Billing\BillingService;
use App\Services\Billing\Gateways\GatewayException;
use App\Services\Billing\Gateways\GatewayRegistry;
use App\Services\Billing\LocalPricing;
use App\Services\Billing\ReceiptPdfRenderer;
use App\Services\PlanLimits;
use App\Support\Markets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BillingController extends Controller
{
    public function index(Request $request)
    {
        $user  = $request->user();
        $owned = $user->ownedTeams()->orderBy('name')->get();
        $tid   = (int) $request->query('team', $owned->first()?->id ?? 0);
        $team  = $owned->firstWhere('id', $tid) ?? $owned->first();

        if (! $team) {
            return redirect()->route('teams.create')->with('error', __('Create a workspace before managing billing.'));
        }

        $plans = Plan::query()
            ->with(['prices' => fn ($q) => $q->where('is_active', true)])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();


        return view('billing.index', [
            'user'          => $user,
            'billTeam'      => $team,
            'ownedTeams'    => $owned,
            'limits'        => PlanLimits::for($user),
            'billingLimits' => PlanLimits::forTeam($team),
            'subscription'  => null,
            'plans'         => $plans,
            'localCountry'  => Markets::guessCountry($request) ?? 'CM',
        ]);
    }

    public function payments(Request $request)
    {
        $user  = $request->user();
        $owned = $user->ownedTeams()->orderBy('name')->get();
        $tid   = (int) $request->query('team', $owned->first()?->id ?? 0);
        $team  = $owned->firstWhere('id', $tid) ?? $owned->first();

        if (! $team) {
            return redirect()->route('teams.create')->with('error', __('Create a workspace before viewing payments.'));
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

    public function checkout(Request $request, Team $team, string $plan, string $interval, GatewayRegistry $gateways, LocalPricing $pricing)
    {
        abort_if($team->owner_id !== $request->user()->id, 403);

        [$planRow, $price, $error] = $this->resolvePlanPrice($plan, $interval);
        if ($error) {
            return $this->checkoutError($error, $team);
        }

        $countries = collect($gateways->supportedCountries())
            ->filter(fn ($c) => $c !== '*' && Markets::exists($c))
            ->sortBy(fn ($c) => Markets::name($c))
            ->values();

        $country = strtoupper((string) $request->query('country', ''));
        if (! Markets::exists($country)) {
            $country = Markets::guessCountry($request) ?? ($countries->contains('CM') ? 'CM' : ($countries->first() ?? 'CM'));
        }

        $options = [];
        foreach ($gateways->availableFor($country) as $code => $gateway) {
            $quote = $pricing->quote($price, $gateway->currencyFor($country), $plan);
            $options[] = [
                'code' => $code,
                'label' => $gateway->label(),
                'description' => $gateway->description($country),
                'kind' => $gateway->kind(),
                'needs_phone' => $gateway->kind() === 'momo',
                'accepts_phone' => $code === 'pawapay' || $gateway->kind() === 'momo',
                'quote' => $quote,
            ];
        }

        return view('billing.checkout', [
            'billTeam'  => $team,
            'plan'      => $planRow,
            'price'     => $price,
            'usd'       => $price->usd_cents / 100,
            'interval'  => $interval,
            'country'   => $country,
            'countries' => $countries,
            'options'   => $options,
            'dialCode'  => Markets::dialCode($country),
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
            return redirect()->route('billing.index')->with('error', __('Invalid plan.'));
        }
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return redirect()->route('billing.index')->with('error', __('Invalid interval.'));
        }

        $team = $user->ownedTeams()->orderBy('name')->first();
        if (! $team) {
            return redirect()->route('teams.create')->with('error', __('Create a workspace before upgrading.'));
        }

        return redirect()->route('billing.checkout', [$team, $plan, $interval]);
    }

    public function checkoutStart(Request $request, Team $team, string $plan, string $interval, GatewayRegistry $gateways, LocalPricing $pricing, BillingService $billing)
    {
        abort_if($team->owner_id !== $request->user()->id, 403);

        [$planRow, $price, $error] = $this->resolvePlanPrice($plan, $interval);
        if ($error) {
            return $this->checkoutError($error, $team);
        }

        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'gateway' => ['required', 'string', 'max:32'],
            'mobile_wallet_number' => ['nullable', 'string', 'max:32'],
        ]);
        $country = strtoupper($data['country']);

        $gateway = $gateways->availableFor($country)[$data['gateway']] ?? null;
        if (! $gateway) {
            return back()->withErrors(['gateway' => __('That payment method is not available for :country.', ['country' => Markets::name($country)])])->withInput();
        }

        $phone = null;
        $rawPhone = trim((string) ($data['mobile_wallet_number'] ?? ''));
        if ($rawPhone !== '') {
            $phone = Markets::normalizePhone($rawPhone, $country);
            if ($phone === null) {
                return back()->withErrors(['mobile_wallet_number' => __('Enter a valid :country mobile number.', ['country' => Markets::name($country)])])->withInput();
            }
        } elseif ($gateway->kind() === 'momo') {
            return back()->withErrors(['mobile_wallet_number' => __('Your Mobile Money number is required.')])->withInput();
        }

        $quote = $pricing->quote($price, $gateway->currencyFor($country), $plan);
        if ($quote === null || $quote['amount'] <= 0) {
            return $this->checkoutError(__('Local pricing is temporarily unavailable. Please try again shortly or pay by card.'), $team);
        }

        $reference = $gateway->code() === 'pawapay'
            ? (string) Str::uuid()
            : 'ssh_'.$team->id.'_'.Str::lower(Str::random(16));

        $payment = BillingPayment::query()->create([
            'team_id' => $team->id,
            'user_id' => $request->user()->id,
            'provider' => $gateway->code(),
            'provider_reference' => $reference,
            'status' => BillingPayment::STATUS_INITIATED,
            'currency' => $quote['currency'],
            'amount_cents' => (int) round($quote['amount'] * 100),
            'plan_code' => $plan,
            'interval' => $interval,
            'payer_phone' => $phone,
            'country' => $country,
        ]);

        $description = 'sshship '.$planRow->name.' ('.$interval.')';
        $returnUrl = route('billing.success', ['team' => $team->id, 'p' => $payment->id]);

        try {
            $result = $gateway->initiate($payment, [
                'phone' => $phone,
                'email' => $request->user()->email,
                'name' => $request->user()->name,
                'description' => $description,
                'statement' => 'sshship '.$planRow->name,
                'return_url' => $returnUrl,
                'cancel_url' => route('billing.checkout', [$team, $plan, $interval, 'country' => $country]),
                'callback_url' => url('/webhooks/'.$gateway->code()),
            ]);
        } catch (GatewayException $e) {
            $billing->markFailed($payment, $e->getMessage());

            return $this->checkoutError($e->getMessage(), $team);
        } catch (\Throwable $e) {
            Log::error('billing: gateway initiate failed', [
                'payment_id' => $payment->id,
                'provider' => $gateway->code(),
                'error' => $e->getMessage(),
            ]);
            $billing->markFailed($payment, 'Could not start payment: '.mb_substr($e->getMessage(), 0, 180));

            return $this->checkoutError(__('We could not start the payment with :method. You have not been charged. Please try again.', ['method' => __($gateway->label())]), $team);
        }

        if ($result->redirectUrl) {
            return redirect()->away($result->redirectUrl);
        }

        $payment->refresh();
        if ($payment->status === BillingPayment::STATUS_INITIATED) {
            $payment->update(['status' => BillingPayment::STATUS_PENDING]);
        }

        return redirect($returnUrl);
    }

    public function success(Request $request, GatewayRegistry $gateways, BillingService $billing)
    {
        $user = $request->user();
        $teamId = (int) $request->query('team', 0);
        $paymentId = (int) $request->query('p', 0);

        $team = $teamId > 0 ? Team::query()->where('id', $teamId)->where('owner_id', $user->id)->first() : null;

        $payment = null;
        if ($team && $paymentId > 0) {
            $payment = BillingPayment::query()->where('id', $paymentId)->where('team_id', $team->id)->first();
        }

        // Ask the provider directly; markPaid() is idempotent so refreshing this page is harmless.
        if ($payment && $payment->isOpen() && ($gateway = $gateways->get($payment->provider)) && $gateway->isConfigured()) {
            try {
                $billing->applyGatewayStatus($payment, $gateway->fetchStatus($payment));
                $payment->refresh();
            } catch (\Throwable $e) {
                Log::info('billing: success-page status check failed', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);
            }
        }

        return view('billing.success', [
            'team' => $team,
            'payment' => $payment,
        ]);
    }

    /**
     * @return array{0: ?Plan, 1: ?PlanPrice, 2: ?string}
     */
    private function resolvePlanPrice(string $plan, string $interval): array
    {
        if (! in_array($plan, PlanLimits::PLANS, true) || $plan === 'free') {
            return [null, null, __('Invalid plan.')];
        }
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return [null, null, __('Invalid interval.')];
        }
        $planRow = Plan::query()->where('code', $plan)->where('is_active', true)->first();
        if (! $planRow) {
            return [null, null, __('Plan not found.')];
        }
        $price = PlanPrice::query()
            ->where('plan_id', $planRow->id)
            ->where('interval', $interval)
            ->where('is_active', true)
            ->first();
        if (! $price || $price->usd_cents <= 0) {
            return [null, null, __('Plan price not configured.')];
        }

        return [$planRow, $price, null];
    }

    public function updateReminders(Request $request, Team $team)
    {
        abort_if($team->owner_id !== $request->user()->id, 403);
        $team->forceFill(['renewal_reminders_enabled' => $request->boolean('enabled')])->save();

        return redirect()->route('billing.index', ['team' => $team->id])
            ->with('status', $team->renewal_reminders_enabled ? __('Renewal reminders turned on.') : __('Renewal reminders turned off.'));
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
