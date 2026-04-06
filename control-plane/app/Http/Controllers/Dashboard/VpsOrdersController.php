<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\VpsOrder;
use App\Support\VpsReseller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;

class VpsOrdersController extends Controller
{
    private function teamQueryForUser($user)
    {
        return Team::query()
            ->where('owner_id', $user->id)
            ->orWhereHas('members', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('accepted_at'));
    }

    public function index(Request $request)
    {
        abort_unless(VpsReseller::enabled(), 404);

        $user = $request->user();

        $teamId = (int) $request->query('team', $user->current_team_id ?? 0);
        $team = $teamId
            ? $this->teamQueryForUser($user)->where('id', $teamId)->first()
            : $this->teamQueryForUser($user)->orderBy('name')->first();

        $orders = VpsOrder::query()
            ->where('user_id', $user->id)
            ->when($team?->id, fn ($q) => $q->where('team_id', $team->id))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('vps-orders.index', [
            'user' => $user,
            'team' => $team,
            'orders' => $orders,
            'enabled' => true,
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(VpsReseller::enabled(), 404);

        $user = $request->user();

        $teamId = (int) $request->query('team', $user->current_team_id ?? 0);
        $team = $teamId
            ? $this->teamQueryForUser($user)->where('id', $teamId)->first()
            : $this->teamQueryForUser($user)->orderBy('name')->first();

        return view('vps-orders.buy', [
            'user' => $user,
            'team' => $team,
            'allowedRegions' => (array) config('vps_reseller.allowed_regions', []),
            'allowedPlans' => (array) config('vps_reseller.allowed_plan_codes', []),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(VpsReseller::enabled(), 404);

        $user = $request->user();

        $request->validate([
            'team_id' => ['nullable', 'integer'],
            'region' => ['required', 'string'],
            'plan_code' => ['required', 'string'],
            'ssh_public_key' => ['required', 'string', 'max:4000'],
            'hostname' => ['nullable', 'string', 'max:64'],
        ]);

        $team = null;
        $teamId = (int) ($request->input('team_id') ?? 0);
        if ($teamId) {
            $team = $this->teamQueryForUser($user)->where('id', $teamId)->first();
            abort_unless($team instanceof Team, 403);
        }

        $region = (string) $request->input('region');
        $planCode = (string) $request->input('plan_code');
        abort_unless(in_array($region, (array) config('vps_reseller.allowed_regions', []), true), 422);
        abort_unless(in_array($planCode, (array) config('vps_reseller.allowed_plan_codes', []), true), 422);

        $sshKey = trim((string) $request->input('ssh_public_key'));
        abort_unless($this->looksLikeSshPublicKey($sshKey), 422);

        $priceId = trim((string) config('vps_reseller.stripe.price_id'));
        abort_unless($priceId !== '' && Str::startsWith($priceId, 'price_'), 500);
        abort_unless((string) config('cashier.secret') !== '', 500);

        $order = VpsOrder::create([
            'user_id' => $user->id,
            'team_id' => $team?->id,
            'provider' => VpsOrder::PROVIDER_CONTABO,
            'plan_code' => $planCode,
            'region' => $region,
            'term' => 'monthly',
            'ssh_public_key' => $sshKey,
            'hostname' => $request->input('hostname') ? trim((string) $request->input('hostname')) : null,
            'status' => VpsOrder::STATUS_PENDING_PAYMENT,
        ]);

        $stripe = Cashier::stripe();
        $session = $stripe->checkout->sessions->create([
            'mode' => 'subscription',
            'line_items' => [[
                'price' => $priceId,
                'quantity' => 1,
            ]],
            'success_url' => route('vps-orders.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('vps-orders.index').($team ? ('?team='.$team->id) : ''),
            'metadata' => [
                'vps_order_id' => (string) $order->id,
                'user_id' => (string) $user->id,
                'team_id' => (string) ($team?->id ?? ''),
            ],
        ]);

        $order->forceFill([
            'stripe_checkout_session_id' => $session->id ?? null,
            'stripe_customer_id' => is_string($session->customer ?? null) ? $session->customer : null,
        ])->save();

        return redirect()->away($session->url);
    }

    public function success(Request $request)
    {
        abort_unless(VpsReseller::enabled(), 404);

        return view('vps-orders.success', [
            'sessionId' => (string) $request->query('session_id', ''),
        ]);
    }

    private function looksLikeSshPublicKey(string $key): bool
    {
        // Minimal, safe allowlist (ed25519 + rsa). We don't accept private keys here.
        return (bool) preg_match('/^(ssh-ed25519|ssh-rsa)\s+[A-Za-z0-9+\/=]+(?:\s+.+)?$/', $key);
    }
}

