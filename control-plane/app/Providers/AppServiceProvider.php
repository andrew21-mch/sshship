<?php

namespace App\Providers;

use App\Listeners\CreatePersonalWorkspaceForNewUser;
use App\Models\AuditLog;
use App\Models\CronJob;
use App\Models\DatabaseBackup;
use App\Models\PersonalAccessToken;
use App\Models\Project;
use App\Models\ProjectEnvironment;
use App\Models\ProjectEnvVar;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Observers\CronJobObserver;
use App\Observers\DatabaseBackupObserver;
use App\Observers\ProjectEnvironmentObserver;
use App\Observers\ProjectEnvVarObserver;
use App\Observers\ProjectObserver;
use App\Observers\ServerAlertRuleObserver;
use App\Observers\ServerObserver;
use App\Observers\TeamMemberObserver;
use App\Observers\TeamObserver;
use App\Observers\UserObserver;
use App\Services\PlanLimits;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\AlertEmailDigest::class);
    }

    public function boot(): void
    {
        // config/stackpilot.php was renamed to config/sshship.php. While a deploy is
        // between syncing code and rebuilding the config cache, the cache still holds
        // the old key: map it so secrets and settings keep resolving.
        if (config('sshship') === null && is_array(config('stackpilot'))) {
            config(['sshship' => config('stackpilot')]);
        }

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Cashier::useCustomerModel(Team::class);

        Server::observe(ServerObserver::class);
        Project::observe(ProjectObserver::class);
        ProjectEnvironment::observe(ProjectEnvironmentObserver::class);
        ProjectEnvVar::observe(ProjectEnvVarObserver::class);
        CronJob::observe(CronJobObserver::class);
        DatabaseBackup::observe(DatabaseBackupObserver::class);
        ServerAlertRule::observe(ServerAlertRuleObserver::class);
        Team::observe(TeamObserver::class);
        TeamMember::observe(TeamMemberObserver::class);
        User::observe(UserObserver::class);

        PersonalAccessToken::created(function (PersonalAccessToken $token): void {
            if ($token->tokenable_type !== User::class) {
                return;
            }
            try {
                $actor = User::query()->find($token->tokenable_id);
                AuditLog::record('api_token.created', null, [
                    'name'      => $token->name,
                    'abilities' => $token->abilities,
                ], $actor);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        PersonalAccessToken::deleted(function (PersonalAccessToken $token): void {
            if ($token->tokenable_type !== User::class) {
                return;
            }
            try {
                $actor = User::query()->find($token->tokenable_id);
                AuditLog::record('api_token.revoked', null, [
                    'name' => $token->name,
                ], $actor);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        Event::listen(Registered::class, CreatePersonalWorkspaceForNewUser::class);

        // Share plan limits with every view so Blade can do @if($limits->can('feature'))
        // without each controller having to pass it manually.
        // This composer runs for EVERY view (each partial and component), so compute once per request.
        // It first runs at render time, after the controller, so plan changes made in the request are seen.
        View::composer('*', function ($view) {
            /** @var \App\Models\User|null $user */
            $user = \Illuminate\Support\Facades\Auth::user();
            if ($user === null) {
                return;
            }

            $request = app()->bound('request') ? request() : null;
            $key = 'view-shared:'.$user->getKey().':'.($user->current_team_id ?? 0);
            $shared = $request?->attributes->get($key);
            if (! is_array($shared)) {
                $shared = [
                    'limits' => PlanLimits::for($user),
                    // Active billing workspace for global expiry/renewal banners.
                    'activeBillingTeam' => $user->current_team_id
                        ? Team::query()->select(['id', 'name', 'plan', 'plan_expires_at'])->find($user->current_team_id)
                        : null,
                ];
                $request?->attributes->set($key, $shared);
            }

            // Never override a "limits" variable a controller passed explicitly.
            if (! array_key_exists('limits', $view->getData())) {
                $view->with('limits', $shared['limits']);
            }
            $view->with('activeBillingTeam', $shared['activeBillingTeam']);
        });
    }
}
