<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Server;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Workspace (team) resource access by role.
 *
 * Viewer: view servers, projects, metrics, logs.
 * Developer: view + deploy, terminal, logs (no create/delete servers or manage alerts).
 * Admin: full manage except billing / workspace ownership.
 * Owner: everything on the workspace.
 */
class TeamAccess
{
    public function __construct(
        private readonly User $user,
    ) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    public function user(): User
    {
        return $this->user;
    }

    /** Role on a team, or null if not a member. */
    public function roleIn(?Team $team): ?string
    {
        if (! $team) {
            return null;
        }

        return $this->user->roleInTeam($team);
    }

    public function roleForServer(Server $server): ?string
    {
        if ($server->team_id) {
            $role = $this->roleIn(Team::query()->find($server->team_id));
            if ($role !== null) {
                return $role;
            }
        }

        if ((int) $server->user_id === (int) $this->user->id) {
            return TeamMember::ROLE_OWNER;
        }

        return null;
    }

    public function roleForProject(Project $project): ?string
    {
        if ($project->team_id) {
            $role = $this->roleIn(Team::query()->find($project->team_id));
            if ($role !== null) {
                return $role;
            }
        }

        if ((int) $project->user_id === (int) $this->user->id) {
            return TeamMember::ROLE_OWNER;
        }

        return null;
    }

    public function canViewServer(Server $server): bool
    {
        return $this->roleForServer($server) !== null;
    }

    public function canManageServer(Server $server): bool
    {
        return in_array($this->roleForServer($server), [
            TeamMember::ROLE_OWNER,
            TeamMember::ROLE_ADMIN,
        ], true);
    }

    /** Deploy, terminal, docker/pm2 logs, quick commands. */
    public function canOperateServer(Server $server): bool
    {
        return in_array($this->roleForServer($server), [
            TeamMember::ROLE_OWNER,
            TeamMember::ROLE_ADMIN,
            TeamMember::ROLE_DEVELOPER,
        ], true);
    }

    public function canViewProject(Project $project): bool
    {
        return $this->roleForProject($project) !== null;
    }

    public function canManageProject(Project $project): bool
    {
        return in_array($this->roleForProject($project), [
            TeamMember::ROLE_OWNER,
            TeamMember::ROLE_ADMIN,
        ], true);
    }

    public function canDeployProject(Project $project): bool
    {
        return in_array($this->roleForProject($project), [
            TeamMember::ROLE_OWNER,
            TeamMember::ROLE_ADMIN,
            TeamMember::ROLE_DEVELOPER,
        ], true);
    }

    /** Create servers/projects in the active workspace. */
    public function canCreateInActiveWorkspace(): bool
    {
        $role = $this->activeWorkspaceRole();
        if ($role === null) {
            // Personal workspace (or cleared stale team pointer)
            return true;
        }

        return in_array($role, [
            TeamMember::ROLE_OWNER,
            TeamMember::ROLE_ADMIN,
            TeamMember::ROLE_DEVELOPER,
        ], true);
    }

    public function canManageActiveWorkspace(): bool
    {
        $role = $this->activeWorkspaceRole();
        if ($role === null) {
            // Personal workspace (or cleared stale team pointer)
            return true;
        }

        return in_array($role, [
            TeamMember::ROLE_OWNER,
            TeamMember::ROLE_ADMIN,
        ], true);
    }

    /**
     * Role in the session workspace, or null for personal.
     * Clears a stale current_team_id when the team is missing or the user is not a member.
     */
    public function activeWorkspaceRole(): ?string
    {
        $teamId = $this->user->current_team_id;
        if (! $teamId) {
            return null;
        }

        // Permission checks call this for every menu item / card on a page; cache per request.
        $request = app()->bound('request') ? request() : null;
        $memoKey = 'team-role:'.$this->user->getKey().':'.$teamId;
        $memo = $request?->attributes->get($memoKey);
        if (is_string($memo)) {
            return $memo;
        }

        $team = Team::query()->find($teamId);
        $role = $this->roleIn($team);
        if ($team && $role !== null) {
            $request?->attributes->set($memoKey, $role);

            return $role;
        }

        // Stale pointer: team deleted, invite never accepted, or membership removed.
        if ((int) $this->user->current_team_id === (int) $teamId) {
            $this->user->forceFill(['current_team_id' => null])->save();
        }

        return null;
    }

    /** Active team for the session, or abort when personal / missing. */
    public function activeTeamOrFail(): Team
    {
        $role = $this->activeWorkspaceRole();
        $teamId = $this->user->current_team_id;
        abort_unless($teamId && $role !== null, 422, 'Select a team workspace to manage on-call.');

        $team = Team::query()->find($teamId);
        abort_unless($team, 403);

        return $team;
    }

    /**
     * Accepted members of the active team (for pickers).
     *
     * @return Builder<\App\Models\User>
     */
    public function teamMembers(): Builder
    {
        $team = $this->activeTeamOrFail();
        $userIds = TeamMember::query()
            ->where('team_id', $team->id)
            ->whereNotNull('accepted_at')
            ->pluck('user_id');

        return User::query()
            ->whereIn('id', $userIds)
            ->orderBy('name');
    }

    public function isViewerOnlyOnServer(Server $server): bool
    {
        return $this->roleForServer($server) === TeamMember::ROLE_VIEWER;
    }

    public function isViewerOnlyOnProject(Project $project): bool
    {
        return $this->roleForProject($project) === TeamMember::ROLE_VIEWER;
    }

    /**
     * Servers visible in the dashboard for the user's active workspace.
     */
    public function serversQuery(): Builder
    {
        $query = Server::query();
        $this->applyWorkspaceScope($query, 'team_id', 'user_id');

        return $query;
    }

    /**
     * Projects visible in the dashboard for the user's active workspace.
     */
    public function projectsQuery(): Builder
    {
        $query = Project::query();
        $this->applyWorkspaceScope($query, 'team_id', 'user_id');

        return $query;
    }

    /** Narrow an existing project query to the active workspace. */
    public function constrainProjects(Builder $query): Builder
    {
        $this->applyWorkspaceScope($query, 'team_id', 'user_id');

        return $query;
    }

    /** Narrow an existing server query to the active workspace. */
    public function constrainServers(Builder $query): Builder
    {
        $this->applyWorkspaceScope($query, 'team_id', 'user_id');

        return $query;
    }

    /**
     * Scope any model with team_id + user_id to the active workspace.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     */
    public function scopeWorkspace(Builder $query, string $teamColumn = 'team_id', string $userColumn = 'user_id'): Builder
    {
        $this->applyWorkspaceScope($query, $teamColumn, $userColumn);

        return $query;
    }

    /** View access to a workspace-owned row (uptime, status page, etc.). */
    public function canViewWorkspaceResource(object $model): bool
    {
        $teamId = $model->team_id ?? null;
        if ($teamId) {
            return $this->roleIn(Team::query()->find($teamId)) !== null;
        }

        return (int) ($model->user_id ?? 0) === (int) $this->user->id;
    }

    /** Create/update/delete workspace-owned rows (admin+ on teams; owner on personal). */
    public function canManageWorkspaceResource(object $model): bool
    {
        $teamId = $model->team_id ?? null;
        if ($teamId) {
            return in_array($this->roleIn(Team::query()->find($teamId)), [
                TeamMember::ROLE_OWNER,
                TeamMember::ROLE_ADMIN,
            ], true);
        }

        return (int) ($model->user_id ?? 0) === (int) $this->user->id;
    }

    public function assertCanViewWorkspaceResource(object $model): void
    {
        abort_unless($this->canViewWorkspaceResource($model), 404);
    }

    public function assertCanManageWorkspaceResource(object $model): void
    {
        abort_unless($this->canViewWorkspaceResource($model), 404);
        abort_unless($this->canManageWorkspaceResource($model), 403);
    }

    /**
     * @param  Builder<\App\Models\Server>|\Illuminate\Database\Eloquent\Builder<\App\Models\Project>  $query
     */
    private function applyWorkspaceScope(Builder $query, string $teamColumn, string $userColumn): void
    {
        // Resolves (and clears) a stale current_team_id before scoping.
        $role = $this->activeWorkspaceRole();
        $teamId = $this->user->current_team_id;

        if ($teamId && $role !== null) {
            $query->where($teamColumn, $teamId);

            return;
        }

        $query->where($userColumn, $this->user->id);
    }

    public function assertCanViewServer(Server $server): void
    {
        abort_unless($this->canViewServer($server), 404);
    }

    public function assertCanManageServer(Server $server): void
    {
        abort_unless($this->canViewServer($server), 404);
        abort_unless($this->canManageServer($server), 403);
    }

    public function assertCanOperateServer(Server $server): void
    {
        abort_unless($this->canViewServer($server), 404);
        abort_unless($this->canOperateServer($server), 403);
    }

    public function assertCanViewProject(Project $project): void
    {
        abort_unless($this->canViewProject($project), 404);
    }

    public function assertCanManageProject(Project $project): void
    {
        abort_unless($this->canViewProject($project), 404);
        abort_unless($this->canManageProject($project), 403);
    }

    public function assertCanDeployProject(Project $project): void
    {
        abort_unless($this->canViewProject($project), 404);
        abort_unless($this->canDeployProject($project), 403);
    }
}
