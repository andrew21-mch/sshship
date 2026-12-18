<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\SupportTicket;
use App\Models\Team;
use App\Models\User;
use App\Services\PlanLimits;
use App\Services\TwoFactorRecovery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminController extends Controller
{
    public function dashboard()
    {
        $stats = [
            'users'         => User::count(),
            'users_today'   => User::whereDate('created_at', today())->count(),
            'servers'       => Server::count(),
            'projects'      => Project::count(),
            'deployments'   => Deployment::count(),
            'deploys_today' => Deployment::whereDate('created_at', today())->count(),
            'support_open'  => SupportTicket::where('status', SupportTicket::STATUS_OPEN)->count(),
        ];

        $planBreakdown = User::selectRaw("COALESCE(plan, 'free') as plan, COUNT(*) as total")
            ->groupBy('plan')
            ->pluck('total', 'plan')
            ->toArray();

        $recentUsers = User::latest()->limit(10)->get();

        return view('admin.dashboard', compact('stats', 'planBreakdown', 'recentUsers'));
    }

    public function users(Request $request)
    {
        // Billing moved to teams; show/filter by the effective plan (team plan when current_team_id is set).
        $effectivePlanSql = <<<SQL
            CASE
              WHEN teams.id IS NOT NULL THEN
                CASE
                  WHEN teams.plan_expires_at IS NOT NULL AND teams.plan_expires_at < CURRENT_TIMESTAMP THEN 'free'
                  ELSE COALESCE(teams.plan, 'free')
                END
              ELSE
                CASE
                  WHEN users.plan_expires_at IS NOT NULL AND users.plan_expires_at < CURRENT_TIMESTAMP THEN 'free'
                  ELSE COALESCE(users.plan, 'free')
                END
            END
        SQL;

        $query = User::query()
            ->leftJoin('teams', 'teams.id', '=', 'users.current_team_id')
            ->select('users.*')
            ->selectRaw("({$effectivePlanSql}) as effective_plan")
            ->withCount(['servers', 'projects']);

        if ($search = $request->input('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($plan = $request->input('plan')) {
            $query->whereRaw("({$effectivePlanSql}) = ?", [$plan]);
        }

        $users = $query->latest()->paginate(30)->withQueryString();

        return view('admin.users', compact('users'));
    }

    public function userShow(User $user)
    {
        $user->loadCount(['servers', 'projects']);
        $deployments = Deployment::whereHas('project', fn ($q) => $q->where('user_id', $user->id))
            ->latest()->limit(20)->get();
        $primaryTeam = Team::where('owner_id', $user->id)->orderBy('id')->first();

        $limitsSnapshot = PlanLimits::for($user);
        $effectivePlan = $limitsSnapshot->plan();
        $planExpiresAt = $limitsSnapshot->billingTeam()?->plan_expires_at ?? $user->plan_expires_at;

        return view('admin.user-show', compact('user', 'deployments', 'primaryTeam', 'effectivePlan', 'planExpiresAt'));
    }

    public function updatePlan(Request $request, User $user)
    {
        $request->validate([
            'plan'            => ['required', 'in:' . implode(',', PlanLimits::PLANS)],
            'plan_expires_at' => ['nullable', 'date'],
        ]);

        $plan = $request->plan;
        $expires = $request->plan_expires_at ? $request->date('plan_expires_at') : null;

        // Billing uses the user's current team when set (see PlanLimits::for). Prefer updating that
        // workspace when this user owns it; otherwise the first owned team.
        $team = null;
        if ($user->current_team_id) {
            $t = Team::query()->find($user->current_team_id);
            if ($t && (int) $t->owner_id === (int) $user->id) {
                $team = $t;
            }
        }
        if ($team === null) {
            $team = Team::query()->where('owner_id', $user->id)->orderBy('id')->first();
        }

        if ($team) {
            $team->update([
                'plan'            => $plan,
                'plan_expires_at' => $expires,
            ]);
        }

        // Keep users.plan in sync so UI that still reads the column (e.g. sidebar badge) matches team billing.
        $user->update([
            'plan'            => $plan,
            'plan_expires_at' => $expires,
        ]);

        $target = $team ? $team->name : 'account';
        $message = $team
            ? "Plan updated to {$plan} for {$user->name} (workspace: {$target})."
            : "Plan updated to {$plan} for {$user->name}.";

        return back()->with('success', $message);
    }

    public function toggleAdmin(User $user)
    {
        if ($user->id === (int) Auth::id()) {
            return back()->with('error', 'You cannot change your own admin status.');
        }

        $user->update(['is_admin' => ! $user->is_admin]);
        $label = $user->is_admin ? 'granted' : 'revoked';

        return back()->with('success', "Admin access {$label} for {$user->name}.");
    }

    /**
     * Remove 2FA from a user who lost their authenticator and recovery codes.
     * Verify the requester's identity out of band before using this.
     */
    public function resetTwoFactor(Request $request, User $user, TwoFactorRecovery $recovery)
    {
        if ($user->id === (int) Auth::id()) {
            return back()->with('error', 'You cannot reset your own 2FA here. Use the two-factor settings page, or ask another admin.');
        }

        $data = $request->validate([
            'admin_password' => ['required', 'current_password'],
            'reason'         => ['required', 'string', 'min:5', 'max:500'],
        ]);

        if (! $user->hasTwoFactorEnabled()) {
            return back()->with('error', "{$user->email} does not have two-factor authentication enabled.");
        }

        $recovery->reset($user, $request->user(), $data['reason'], 'admin_panel');

        return back()->with('success', "Two-factor authentication reset for {$user->email}. Their sessions were signed out and they were emailed a notice.");
    }

    public function destroyUser(Request $request, User $user)
    {
        if ($user->id === (int) Auth::id()) {
            return back()->with('error', 'You cannot delete yourself.');
        }

        $user->delete();

        return redirect()->route('admin.users')->with('success', "User {$user->email} deleted.");
    }
}
