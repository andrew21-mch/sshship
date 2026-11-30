<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PlanLimits
{
    public const PLANS = ['free', 'starter', 'pro', 'business'];

    private const LIMITS = [
        'free'     => ['servers' => 1,    'projects' => 3,    'deploys_per_month' => 50,          'previews' => 0],
        'starter'  => ['servers' => 5,    'projects' => PHP_INT_MAX, 'deploys_per_month' => PHP_INT_MAX, 'previews' => 1],
        'pro'      => ['servers' => PHP_INT_MAX, 'projects' => PHP_INT_MAX, 'deploys_per_month' => PHP_INT_MAX, 'previews' => 5],
        'business' => ['servers' => PHP_INT_MAX, 'projects' => PHP_INT_MAX, 'deploys_per_month' => PHP_INT_MAX, 'previews' => 20],
    ];

    private const FEATURES = [
        'docker'         => [false, true, true, true],
        'ssh_terminal'   => [false, true, true, true],
        'server_files'   => [false, false, true, true],
        'metrics'        => [false, true, true, true],
        'alerts'         => [false, true, true, true],
        'status_pages'   => [false, false, true, true],
        // Docker/systemd UI, live logs, log-pattern alerts (Pro+). Starter = metrics + SSH terminal + threshold alerts.
        'docker_monitoring' => [false, false, true, true],
        'compliance_scanning' => [false, false, true, true],
        'downtime_risk' => [false, false, true, true],
        'rollback'       => [false, true, true, true],
        'log_viewer'     => [false, true, true, true],
        'cron_jobs'      => [false, true, true, true],
        'teams'          => [false, false, true, true],
        'multi_server'   => [false, false, true, true],
        'environments'   => [false, false, true, true],
        'db_backups'     => [false, false, true, true],
        'object_storage' => [false, false, true, true],
        'github_runners' => [false, false, true, true],
        'migration'      => [false, false, true, true],
        'audit_log'      => [false, false, true, true],
        'audit_export'   => [false, false, false, true],
        'sso'            => [false, false, false, true],
        'zero_downtime'  => [false, true, true, true],
        'api_tokens'     => [false, true, true, true],
        'gitlab_webhook' => [false, true, true, true],
        // Pull-request preview environments; how many may run at once is maxPreviews().
        'previews'       => [false, true, true, true],
    ];

    private string $plan;

    private function __construct(
        private readonly User $user,
        private readonly ?Team $billingTeam,
    ) {
        $this->plan = $this->resolveEffectivePlan();
    }

    public static function for(User $user): self
    {
        $team = $user->current_team_id ? Team::query()->find($user->current_team_id) : null;

        return new self($user, $team);
    }

    public static function forTeam(Team $team): self
    {
        return new self($team->owner, $team);
    }

    public static function forProject(Project $project): self
    {
        $team = $project->team_id ? Team::query()->find($project->team_id) : null;

        return new self($project->user, $team);
    }

    private function resolveEffectivePlan(): string
    {
        if ($this->billingTeam) {
            $plan = $this->billingTeam->plan ?? 'free';
            if ($this->billingTeam->plan_expires_at?->isPast()) {
                return 'free';
            }
        } else {
            $plan = $this->user->plan ?? 'free';
            if ($this->user->plan_expires_at?->isPast()) {
                return 'free';
            }
        }

        return in_array($plan, self::PLANS, true) ? $plan : 'free';
    }

    private function counterModel(): Model
    {
        return $this->billingTeam ?? $this->user;
    }

    public function plan(): string { return $this->plan; }
    public function planLabel(): string { return ucfirst($this->plan); }
    public function isFree(): bool { return $this->plan === 'free'; }
    public function isStarter(): bool { return $this->plan === 'starter'; }
    public function isPro(): bool { return $this->plan === 'pro'; }
    public function isBusiness(): bool { return $this->plan === 'business'; }
    public function billingTeam(): ?Team { return $this->billingTeam; }

    public function maxServers(): int { return self::LIMITS[$this->plan]['servers']; }
    public function maxProjects(): int { return self::LIMITS[$this->plan]['projects']; }
    public function maxDeploysPerMonth(): int { return self::LIMITS[$this->plan]['deploys_per_month']; }
    /** Active preview environments allowed per project at the same time. */
    public function maxPreviews(): int { return self::LIMITS[$this->plan]['previews']; }

    public function canAddServer(): bool
    {
        if ($this->maxServers() === PHP_INT_MAX) {
            return true;
        }
        $n = $this->billingTeam
            ? Server::where('team_id', $this->billingTeam->id)->count()
            : Server::where('user_id', $this->user->id)->whereNull('team_id')->count();

        return $n < $this->maxServers();
    }

    public function canAddProject(): bool
    {
        if ($this->maxProjects() === PHP_INT_MAX) {
            return true;
        }
        $n = $this->billingTeam
            ? Project::where('team_id', $this->billingTeam->id)->count()
            : Project::where('user_id', $this->user->id)->whereNull('team_id')->count();

        return $n < $this->maxProjects();
    }

    public function canDeploy(): bool
    {
        if ($this->maxDeploysPerMonth() === PHP_INT_MAX) {
            return true;
        }
        $this->resetMonthlyCountIfNeeded();
        $m = $this->counterModel()->fresh();

        return (int) $m->deployments_this_month < $this->maxDeploysPerMonth();
    }

    public function incrementDeployCount(): void
    {
        $this->resetMonthlyCountIfNeeded();
        $this->counterModel()->increment('deployments_this_month');
    }

    private function resetMonthlyCountIfNeeded(): void
    {
        $model = $this->counterModel();
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $cur = $model->deployments_month
            ? (is_string($model->deployments_month) ? $model->deployments_month : $model->deployments_month->toDateString())
            : null;
        if (! $cur || $cur < $monthStart) {
            $model->update(['deployments_this_month' => 0, 'deployments_month' => $today]);
            $model->refresh();
        }
    }

    public function can(string $feature): bool
    {
        if (! isset(self::FEATURES[$feature])) {
            return false;
        }
        $i = array_search($this->plan, self::PLANS, true);

        return self::FEATURES[$feature][$i] === true;
    }

    public function cannot(string $feature): bool { return ! $this->can($feature); }

    public function requiredPlanFor(string $feature): ?string
    {
        if (! isset(self::FEATURES[$feature])) {
            return null;
        }
        foreach (self::PLANS as $i => $p) {
            if (self::FEATURES[$feature][$i]) {
                return $p;
            }
        }

        return null;
    }

    public function upgradeMessage(string $feature): string
    {
        $r = $this->requiredPlanFor($feature);

        return $r ? 'This feature requires the ' . ucfirst($r) . ' plan or higher.' : 'This feature is not available on your plan.';
    }

    public function usageSummary(): array
    {
        $this->resetMonthlyCountIfNeeded();
        $m = $this->counterModel()->fresh();
        $servers = $this->billingTeam
            ? Server::where('team_id', $this->billingTeam->id)->count()
            : Server::where('user_id', $this->user->id)->whereNull('team_id')->count();
        $projects = $this->billingTeam
            ? Project::where('team_id', $this->billingTeam->id)->count()
            : Project::where('user_id', $this->user->id)->whereNull('team_id')->count();

        return [
            'plan'          => $this->plan,
            'servers_used'  => $servers,
            'servers_max'   => $this->maxServers(),
            'projects_used' => $projects,
            'projects_max'  => $this->maxProjects(),
            'deploys_used'  => (int) $m->deployments_this_month,
            'deploys_max'   => $this->maxDeploysPerMonth(),
        ];
    }
}
