<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $access = $this->teamAccess($request);

        $servers = $access->serversQuery()->with('latestMetric')->get();
        $projects = $access->projectsQuery()->with([
            'server:id,name',
            'deployments' => fn ($q) => $q->latest('id')->limit(1),
        ])->get();

        $deploymentsToday = Deployment::query()
            ->whereHas('project', fn ($q) => $access->constrainProjects($q))
            ->whereDate('created_at', today())
            ->count();

        $successToday = Deployment::query()
            ->whereHas('project', fn ($q) => $access->constrainProjects($q))
            ->whereDate('created_at', today())
            ->where('status', Deployment::STATUS_SUCCESS)
            ->count();

        $failedToday = Deployment::query()
            ->whereHas('project', fn ($q) => $access->constrainProjects($q))
            ->whereDate('created_at', today())
            ->where('status', Deployment::STATUS_FAILED)
            ->count();

        $healthUp   = $projects->where('health_check_status', \App\Models\Project::HEALTH_UP)->count();
        $healthDown = $projects->where('health_check_status', \App\Models\Project::HEALTH_DOWN)->count();

        $recentDeployments = Deployment::query()
            ->whereHas('project', fn ($q) => $access->constrainProjects($q))
            ->with('project:id,name')
            ->latest('id')
            ->limit(10)
            ->get();

        $onboardingHasServer   = $access->serversQuery()->exists();
        $onboardingHasProject  = $access->projectsQuery()->exists();
        $onboardingHasDeployOk = Deployment::query()
            ->whereHas('project', fn ($q) => $access->constrainProjects($q))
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
