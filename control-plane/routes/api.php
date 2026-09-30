<?php

use App\Http\Controllers\Api\InternalTerminalController;
use App\Http\Controllers\Api\OpenclawController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeploymentController;
use App\Http\Controllers\Api\V1\GitHubWebhookController;
use App\Http\Controllers\Api\V1\GitLabWebhookController;
use App\Http\Controllers\Api\V1\ProjectArtifactController;
use App\Http\Controllers\Api\V1\AlertDeliveryController;
use App\Http\Controllers\Api\V1\MonitoringController;
use App\Http\Controllers\Api\V1\MonitoringUptimeController;
use App\Http\Controllers\Api\V1\ObservatoryDashboardController;
use App\Http\Controllers\Api\V1\OnCallController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ServerController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Internal: called by Go executor to exchange a one-time terminal token for SSH credentials.
// Authenticated via shared secret (Bearer token or X-Executor-Secret header).
Route::post('/internal/terminal/credentials', function (Request $request) {
    // Use config() (not env()) so this keeps working
    // even if config is cached in production.
    $secret = (string) config('executor.shared_secret', '');
    $auth   = $request->bearerToken()
           ?? $request->header('X-Executor-Secret', '');

    if ($secret === '' || ! hash_equals($secret, (string) $auth)) {
        return response()->json(['error' => 'unauthorized'], 401);
    }

    return app(InternalTerminalController::class)->credentials($request);
});

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/login/two-factor', [AuthController::class, 'loginTwoFactor'])->middleware('throttle:login');
    Route::post('/auth/handoff', [AuthController::class, 'handoff'])->middleware('throttle:login');
    Route::post('/sso/start', [\App\Http\Controllers\Api\V1\SsoAuthApiController::class, 'start'])->middleware('throttle:10,1');

    Route::post('/webhooks/github/{project}', [GitHubWebhookController::class, 'handle'])
        ->middleware('throttle:webhooks');
    Route::post('/webhooks/gitlab/{project}', [GitLabWebhookController::class, 'handle'])
        ->middleware('throttle:webhooks');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::middleware('ability:read,deploy,admin')->group(function (): void {
            Route::get('teams/sso', [\App\Http\Controllers\Api\V1\TeamSsoApiController::class, 'index']);
            Route::get('teams/{team}/sso', [\App\Http\Controllers\Api\V1\TeamSsoApiController::class, 'show']);
            Route::post('teams/{team}/sso', [\App\Http\Controllers\Api\V1\TeamSsoApiController::class, 'store']);
            Route::put('teams/{team}/sso', [\App\Http\Controllers\Api\V1\TeamSsoApiController::class, 'update']);
            Route::put('teams/{team}/sso/policy', [\App\Http\Controllers\Api\V1\TeamSsoApiController::class, 'updatePolicy']);
            Route::post('teams/{team}/sso/test', [\App\Http\Controllers\Api\V1\TeamSsoApiController::class, 'test']);
            Route::delete('teams/{team}/sso', [\App\Http\Controllers\Api\V1\TeamSsoApiController::class, 'destroy']);

            Route::get('monitoring/overview',                          [MonitoringController::class, 'overview']);
            Route::get('monitoring/alerts/recent',                      [MonitoringController::class, 'recentAlerts']);
            Route::post('monitoring/alerts/ack-all',                    [MonitoringController::class, 'acknowledgeAlerts']);
            Route::post('monitoring/alerts/{alert}/ack',                [MonitoringController::class, 'acknowledgeAlert']);
            Route::get('monitoring/uptime',                             [MonitoringUptimeController::class, 'index']);
            Route::get('monitoring/uptime/incidents',                   [MonitoringUptimeController::class, 'incidents']);
            Route::get('monitoring/uptime/{check}',                     [MonitoringUptimeController::class, 'show']);
            Route::get('monitoring/alert-delivery',                     [AlertDeliveryController::class, 'show']);
            Route::put('monitoring/alert-delivery',                     [AlertDeliveryController::class, 'update']);
            Route::get('monitoring/on-call',                            [OnCallController::class, 'show']);
            Route::put('monitoring/on-call',                            [OnCallController::class, 'update']);
            Route::get('servers/{server:id}/metrics',                [MonitoringController::class, 'serverMetrics']);
            Route::get('servers/{server:id}/annotations',            [MonitoringController::class, 'serverAnnotations']);
            Route::get('servers/{server:id}/filesystems',            [MonitoringController::class, 'serverFilesystems']);
            Route::get('servers/{server:id}/runtime',                [MonitoringController::class, 'serverRuntime']);
            Route::get('servers/{server:id}/runtime/docker-logs',    [MonitoringController::class, 'dockerLogs']);
            Route::get('servers/{server:id}/runtime/pm2-logs',       [MonitoringController::class, 'pm2Logs']);
            Route::get('observatory/dashboards',                     [ObservatoryDashboardController::class, 'index']);
            Route::post('observatory/dashboards',                    [ObservatoryDashboardController::class, 'store']);
            Route::put('observatory/dashboards/{dashboard}',         [ObservatoryDashboardController::class, 'update']);
            Route::delete('observatory/dashboards/{dashboard}',      [ObservatoryDashboardController::class, 'destroy']);
            Route::get('servers',                                      [ServerController::class, 'index']);
            Route::get('servers/{server:id}',                          [ServerController::class, 'show']);
            Route::get('projects',                                     [ProjectController::class, 'index']);
            Route::get('projects/{project}',                           [ProjectController::class, 'show']);
            Route::get('projects/{project}/deployments',               [DeploymentController::class, 'index']);
            Route::get('projects/{project}/deployments/{deployment}',  [DeploymentController::class, 'show']);
        });

        // ── Deploy endpoints (require 'deploy' or 'admin' / wildcard) ──
        Route::middleware('ability:deploy,admin')->group(function (): void {
            Route::post('projects/{project}/artifact',    [ProjectArtifactController::class, 'store']);
            Route::post('projects/{project}/deployments', [DeploymentController::class, 'store']);
        });

        // ── Admin endpoints (require 'admin' / wildcard) ──
        Route::middleware('ability:admin')->group(function (): void {
            Route::post('servers/{server:id}/test-ssh', [ServerController::class, 'testSsh']);
            Route::post('servers', [ServerController::class, 'store']);
            Route::match(['put', 'patch'], 'servers/{server:id}', [ServerController::class, 'update']);
            Route::delete('servers/{server:id}', [ServerController::class, 'destroy']);
            Route::post('monitoring/uptime', [MonitoringUptimeController::class, 'store']);
            Route::match(['put', 'patch'], 'monitoring/uptime/{check}', [MonitoringUptimeController::class, 'update']);
            Route::delete('monitoring/uptime/{check}', [MonitoringUptimeController::class, 'destroy']);
            Route::apiResource('projects', ProjectController::class)->except(['index', 'show']);
        });
    });
});

// OpenClaw integration API (authenticated via OpenClaw token, not Sanctum).
Route::prefix('openclaw')->name('api.openclaw.')->middleware(['openclaw', 'throttle:api'])->group(function (): void {
    Route::get('/servers', [OpenclawController::class, 'servers'])->name('servers');
    Route::get('/projects', [OpenclawController::class, 'projects'])->name('projects');
    Route::get('/deployments', [OpenclawController::class, 'deployments'])->name('deployments');
    Route::get('/deployments/{deployment}', [OpenclawController::class, 'deploymentShow'])->name('deployments.show');
    Route::post('/projects/{project}/deploy', [OpenclawController::class, 'projectDeploy'])->name('projects.deploy');
});
