<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Server;
use App\Services\TeamAccess;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function teamAccess(Request $request): TeamAccess
    {
        return TeamAccess::for($request->user());
    }

    protected function authorizeServerView(Request $request, Server $server): void
    {
        $this->teamAccess($request)->assertCanViewServer($server);
    }

    protected function authorizeServerManage(Request $request, Server $server): void
    {
        $this->teamAccess($request)->assertCanManageServer($server);
    }

    protected function authorizeServerOperate(Request $request, Server $server): void
    {
        $this->teamAccess($request)->assertCanOperateServer($server);
    }

    protected function authorizeProjectView(Request $request, Project $project): void
    {
        $this->teamAccess($request)->assertCanViewProject($project);
    }

    protected function authorizeProjectManage(Request $request, Project $project): void
    {
        $this->teamAccess($request)->assertCanManageProject($project);
    }

    protected function authorizeProjectDeploy(Request $request, Project $project): void
    {
        $this->teamAccess($request)->assertCanDeployProject($project);
    }

    protected function authorizeWorkspaceResourceView(Request $request, object $model): void
    {
        $this->teamAccess($request)->assertCanViewWorkspaceResource($model);
    }

    protected function authorizeWorkspaceResourceManage(Request $request, object $model): void
    {
        $this->teamAccess($request)->assertCanManageWorkspaceResource($model);
    }
}
