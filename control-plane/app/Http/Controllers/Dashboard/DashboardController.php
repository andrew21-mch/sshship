<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $servers  = $user->servers()->with('latestMetric')->get();
        $projects = $user->projects()->with([
            'server:id,name',
            'deployments' => fn ($q) => $q->latest('id')->limit(1),
        ])->get();

        $deploymentsToday = Deployment::query()
            ->whereHas('project', fn ($q) => $q->where('user_id', $user->id))
            ->whereDate('created_at', today())
            ->count();

        $successToday = Deployment::query()
            ->whereHas('project', fn ($q) => $q->where('user_id', $user->id))
            ->whereDate('created_at', today())
            ->where('status', Deployment::STATUS_SUCCESS)
            ->count();

        $failedToday = Deployment::query()
            ->whereHas('project', fn ($q) => $q->where('user_id', $user->id))
            ->whereDate('created_at', today())
            ->where('status', Deployment::STATUS_FAILED)
            ->count();

        $healthUp   = $projects->where('health_check_status', Project::HEALTH_UP)->count();
        $healthDown = $projects->where('health_check_status', Project::HEALTH_DOWN)->count();

        $recentDeployments = Deployment::query()
            ->whereHas('project', fn ($q) => $q->where('user_id', $user->id))
            ->with('project:id,name')
            ->latest('id')
            ->limit(10)
            ->get();

        $onboardingHasServer   = $user->servers()->exists();
        $onboardingHasProject  = $user->projects()->exists();
        $onboardingHasDeployOk = Deployment::query()
            ->whereHas('project', fn ($q) => $q->where('user_id', $user->id))
            ->where('status', Deployment::STATUS_SUCCESS)
            ->exists();

        return view('dashboard.index', [
            'title'             => 'Dashboard',
            'servers'           => $servers,
            'projects'          => $projects,
            'deploymentsToday'  => $deploymentsToday,
            'successToday'      => $successToday,
            'failedToday'       => $failedToday,
            'healthUp'          => $healthUp,
            'healthDown'        => $healthDown,
            'recentDeployments' => $recentDeployments,
            'onboardingHasServer'   => $onboardingHasServer,
            'onboardingHasProject'  => $onboardingHasProject,
            'onboardingHasDeployOk' => $onboardingHasDeployOk,
        ]);
    }
}
