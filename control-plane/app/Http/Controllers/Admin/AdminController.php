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

        return view('admin.user-show', compact('user', 'deployments', 'primaryTeam'));
    }

    public function updatePlan(Request $request, User $user)
    {
        $request->validate([
            'plan'            => ['required', 'in:' . implode(',', PlanLimits::PLANS)],
            'plan_expires_at' => ['nullable', 'date'],
        ]);

        $team = Team::where('owner_id', $user->id)->orderBy('id')->first();
        if ($team) {
            $team->update([
                'plan'            => $request->plan,
                'plan_expires_at' => $request->plan_expires_at ?: null,
            ]);
        }

        return back()->with('success', "Plan updated to {$request->plan} for {$user->name}'s primary workspace.");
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

    public function destroyUser(Request $request, User $user)
    {
        if ($user->id === (int) Auth::id()) {
            return back()->with('error', 'You cannot delete yourself.');
        }

        $user->delete();

        return redirect()->route('admin.users')->with('success', "User {$user->email} deleted.");
    }
}
