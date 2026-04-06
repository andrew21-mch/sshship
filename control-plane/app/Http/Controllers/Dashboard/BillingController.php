<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Team;
use App\Services\PlanLimits;
use App\Services\StripePlanMapper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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

        return view('billing.index', [
            'user'          => $user,
            'billTeam'      => $team,
            'ownedTeams'    => $owned,
            'limits'        => PlanLimits::for($user),
            'billingLimits' => PlanLimits::forTeam($team),
            'subscription'  => $team->subscription('default'),
        ]);
    }

    public function checkout(Request $request, Team $team, string $plan, string $interval = 'monthly')
    {
        abort_if($team->owner_id !== $request->user()->id, 403);

        $key = $plan . '.' . $interval;
        if (! isset(self::PRICE_CONFIG[$key])) {
            return $this->checkoutError('Invalid plan.', $team);
        }
        if (! config('cashier.secret')) {
            return $this->checkoutError('Payments are not configured on this instance yet. Contact whoever runs this StackPilot app.', $team);
        }

        $cfgKey  = self::PRICE_CONFIG[$key];
        $priceId = trim((string) config('stackpilot.billing.' . $cfgKey));
        if (! preg_match('/^price_[a-zA-Z0-9]{14,}$/', $priceId)) {
            return $this->checkoutError('Subscription plans are not fully configured. Contact whoever runs this StackPilot app.', $team);
        }

        $team->load('owner');

        try {
            $b = $team->newSubscription('default', $priceId)
                ->allowPromotionCodes()
                ->withMetadata([
                    'team_id'  => (string) $team->id,
                    'plan'     => $plan,
                    'interval' => $interval,
                ]);

            $trial = (int) config('stackpilot.billing.trial_days', 0);
            if ($trial > 0) {
                $b->trialDays($trial);
            }

            AuditLog::record('billing.checkout_started', $team, [
                'plan'     => $plan,
                'interval' => $interval,
            ], $request->user());

            return $b->checkout([
                'success_url' => route('billing.success') . '?session_id={CHECKOUT_SESSION_ID}&team=' . $team->id,
                'cancel_url'  => route('billing.index', ['team' => $team->id]),
            ]);
        } catch (\Exception $e) {
            return $this->checkoutError($e->getMessage(), $team);
        }
    }

    /**
     * Stripe webhooks are often missing on localhost — sync plan from the Checkout Session here.
     */
    public function success(Request $request)
    {
        $sessionId = $request->query('session_id');
        $teamId    = (int) $request->query('team', 0);
        $user      = $request->user();

        if ($sessionId && $teamId && $user) {
            $team = Team::query()->where('id', $teamId)->where('owner_id', $user->id)->first();
            if ($team) {
                try {
                    $stripe  = Cashier::stripe();
                    $session = $stripe->checkout->sessions->retrieve($sessionId, [
                        'expand' => ['subscription', 'line_items.data.price'],
                    ]);

                    $customerId = is_string($session->customer)
                        ? $session->customer
                        : ($session->customer->id ?? null);

                    if ($customerId) {
                        $team->forceFill(['stripe_id' => $customerId])->save();
                    }

                    $subObj = $session->subscription;
                    $subId  = is_string($subObj) ? $subObj : ($subObj->id ?? null);

                    if ($subId) {
                        $sub = is_object($subObj) && ! is_string($subObj)
                            ? $subObj
                            : $stripe->subscriptions->retrieve($subId, ['expand' => ['items.data.price']]);

                        $priceId = $sub->items->data[0]->price->id ?? null;
                        $plan    = StripePlanMapper::planFromPriceId($priceId);

                        if (! $plan && isset($sub->metadata['plan'])) {
                            $metaPlan = (string) $sub->metadata['plan'];
                            if (in_array($metaPlan, PlanLimits::PLANS, true) && $metaPlan !== 'free') {
                                $plan = $metaPlan;
                            }
                        }

                        $syncableStatus = in_array($sub->status, ['active', 'trialing', 'past_due'], true);

                        if ($plan && $syncableStatus) {
                            $team->update([
                                'stripe_id'       => $customerId ?? $team->stripe_id,
                                'plan'            => $plan,
                                'plan_expires_at' => ! empty($sub->current_period_end)
                                    ? Carbon::createFromTimestamp($sub->current_period_end)
                                    : null,
                            ]);

                            $trialEnds = ! empty($sub->trial_end)
                                ? Carbon::createFromTimestamp($sub->trial_end)
                                : null;

                            $subscription = $team->subscriptions()->updateOrCreate(
                                ['stripe_id' => $sub->id],
                                [
                                    'type'           => 'default',
                                    'stripe_status' => $sub->status,
                                    'stripe_price'  => $priceId,
                                    'quantity'      => $sub->items->data[0]->quantity ?? null,
                                    'trial_ends_at' => $trialEnds,
                                    'ends_at'       => null,
                                ]
                            );

                            $item    = $sub->items->data[0];
                            $product = $item->price->product;
                            $subscription->items()->updateOrCreate(
                                ['stripe_id' => $item->id],
                                [
                                    'stripe_product' => is_string($product) ? $product : ($product->id ?? ''),
                                    'stripe_price'   => $item->price->id,
                                    'quantity'       => $item->quantity ?? null,
                                ]
                            );
                        } else {
                            Log::warning('billing.success: did not sync team plan', [
                                'team_id'   => $teamId,
                                'sub_id'    => $subId,
                                'status'    => $sub->status ?? null,
                                'price_id'  => $priceId,
                                'plan'      => $plan,
                                'has_items' => isset($sub->items->data[0]),
                            ]);
                        }
                    } elseif (($session->payment_status ?? '') === 'paid' && $session->mode === 'subscription') {
                        // Subscription id missing on session (rare); infer price from line items.
                        $lines = $session->line_items->data ?? [];
                        $linePriceId = $lines[0]->price->id ?? $lines[0]->price ?? null;
                        $plan        = StripePlanMapper::planFromPriceId(is_string($linePriceId) ? $linePriceId : null);

                        if ($plan && $customerId) {
                            $team->forceFill([
                                'stripe_id' => $customerId,
                                'plan'      => $plan,
                            ])->save();
                            $user->update(['current_team_id' => $team->id]);
                        }
                    }

                    $user->update(['current_team_id' => $team->id]);
                } catch (\Throwable $e) {
                    Log::warning('billing.success sync failed', [
                        'message' => $e->getMessage(),
                        'team_id' => $teamId,
                    ]);
                }
            }
        }

        return view('billing.success', ['teamId' => $teamId]);
    }

    public function portal(Request $request, Team $team)
    {
        abort_if($team->owner_id !== $request->user()->id, 403);
        if (! $team->hasStripeId()) {
            return back()->with('error', 'No billing account for this workspace.');
        }

        return $team->redirectToBillingPortal(route('billing.index', ['team' => $team->id]));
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
