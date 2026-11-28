<?php

use App\Http\Controllers\Api\InternalTerminalController;
use App\Http\Controllers\Dashboard\ObservatoryHandoffController;
use App\Http\Controllers\Api\OpenclawController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeploymentController;
use App\Http\Controllers\Api\V1\GitHubWebhookController;
use App\Http\Controllers\Api\V1\GitLabWebhookController;
use App\Http\Controllers\Api\V1\ProjectArtifactController;
use App\Http\Controllers\Api\V1\AlertDeliveryController;
use App\Http\Controllers\Api\V1\AlertMuteController;
use App\Http\Controllers\Api\V1\HeartbeatController;
use App\Http\Controllers\Api\V1\MonitoringController;
use App\Http\Controllers\Api\V1\MonitoringUptimeController;
use App\Http\Controllers\Api\V1\ObservatoryDashboardController;
use App\Http\Controllers\Api\V1\OnCallController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\PushDeviceController;
use App\Http\Controllers\Api\V1\ServerController;
use App\Http\Controllers\Api\V1\ServerMonitoringConfigController;
use App\Http\Controllers\Api\V1\StatusPageApiController;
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

    Route::match(['get', 'post'], '/heartbeat/{token}', [HeartbeatController::class, 'ping'])
        ->middleware('throttle:120,1');

    Route::middleware(['auth:sanctum', 'verified', 'throttle:api'])->group(function (): void {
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

            Route::post('observatory/open', [ObservatoryHandoffController::class, 'open']);
            Route::get('monitoring/overview',                          [MonitoringController::class, 'overview']);
            Route::get('monitoring/disk-growth',                       [MonitoringController::class, 'diskGrowth']);
            Route::get('monitoring/alerts/recent',                      [MonitoringController::class, 'recentAlerts']);
            Route::post('monitoring/alerts/ack-all',                    [MonitoringController::class, 'acknowledgeAlerts']);
            Route::post('monitoring/alerts/{alert}/ack',                [MonitoringController::class, 'acknowledgeAlert']);
            Route::get('monitoring/uptime',                             [MonitoringUptimeController::class, 'index']);
            Route::get('monitoring/uptime/incidents',                   [MonitoringUptimeController::class, 'incidents']);
            Route::get('monitoring/uptime/{check}',                     [MonitoringUptimeController::class, 'show']);
            Route::get('monitoring/alert-delivery',                     [AlertDeliveryController::class, 'show']);
            Route::put('monitoring/alert-delivery',                     [AlertDeliveryController::class, 'update']);
            Route::get('monitoring/push-devices',                       [PushDeviceController::class, 'index']);
            Route::post('monitoring/push-devices',                      [PushDeviceController::class, 'store']);
            Route::delete('monitoring/push-devices/{device}',           [PushDeviceController::class, 'destroy']);
            Route::delete('monitoring/push-devices',                    [PushDeviceController::class, 'destroyByToken']);
            Route::get('monitoring/web-push',                           [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'show']);
            Route::post('monitoring/web-push/subscribe',                [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'subscribe'])->middleware('throttle:20,1');
            Route::post('monitoring/web-push/unsubscribe',              [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'unsubscribe']);
            Route::put('monitoring/web-push/preferences',               [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'preferences']);
            Route::post('monitoring/web-push/test',                     [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'test'])->middleware('throttle:6,1');
            Route::delete('monitoring/web-push/devices/{subscription}', [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'destroy']);
            Route::get('monitoring/on-call',                            [OnCallController::class, 'show']);
            Route::put('monitoring/on-call',                            [OnCallController::class, 'update']);
            Route::post('monitoring/on-call/escalations/{escalation}/ack', [OnCallController::class, 'acknowledge']);
            Route::get('monitoring/alert-mutes',                       [AlertMuteController::class, 'index']);
            Route::post('monitoring/alert-mutes',                      [AlertMuteController::class, 'store']);
            Route::delete('monitoring/alert-mutes/{mute}',             [AlertMuteController::class, 'destroy']);
            Route::get('monitoring/status-pages',                      [StatusPageApiController::class, 'index']);
            Route::get('monitoring/status-pages/{statusPage}',         [StatusPageApiController::class, 'show']);
            Route::get('servers/{server}/metrics',                [MonitoringController::class, 'serverMetrics']);
            Route::get('servers/{server}/annotations',            [MonitoringController::class, 'serverAnnotations']);
            Route::get('servers/{server}/filesystems',            [MonitoringController::class, 'serverFilesystems']);
            Route::get('servers/{server}/runtime',                [MonitoringController::class, 'serverRuntime']);
            Route::get('servers/{server}/runtime/docker-logs',    [MonitoringController::class, 'dockerLogs']);
            Route::get('servers/{server}/runtime/docker-logs/download', [MonitoringController::class, 'dockerLogsDownload']);
            Route::get('servers/{server}/runtime/pm2-logs',       [MonitoringController::class, 'pm2Logs']);
            Route::get('servers/{server}/runtime/pm2-logs/download', [MonitoringController::class, 'pm2LogsDownload']);
            Route::get('servers/{server}/runtime/journal-logs',   [MonitoringController::class, 'journalLogs']);
            Route::get('servers/{server}/runtime/journal-logs/download', [MonitoringController::class, 'journalLogsDownload']);
            Route::get('servers/{server}/alert-rules',            [ServerMonitoringConfigController::class, 'alertRulesIndex']);
            Route::get('servers/{server}/systemd-watches',        [ServerMonitoringConfigController::class, 'systemdWatchesIndex']);
            Route::get('servers/{server}/log-alerts',             [ServerMonitoringConfigController::class, 'logAlertsIndex']);
            Route::post('servers/{server}/collect-metrics',       [ServerMonitoringConfigController::class, 'collectMetrics']);
            Route::get('observatory/dashboards',                     [ObservatoryDashboardController::class, 'index']);
            Route::post('observatory/dashboards',                    [ObservatoryDashboardController::class, 'store']);
            Route::put('observatory/dashboards/{dashboard}',         [ObservatoryDashboardController::class, 'update']);
            Route::delete('observatory/dashboards/{dashboard}',      [ObservatoryDashboardController::class, 'destroy']);
            Route::get('servers',                                      [ServerController::class, 'index']);
            Route::get('servers/{server}',                          [ServerController::class, 'show']);
            Route::get('projects',                                     [ProjectController::class, 'index']);
            Route::get('projects/{project}',                           [ProjectController::class, 'show']);
            Route::get('projects/{project}/deployments',               [DeploymentController::class, 'index']);
            Route::get('projects/{project}/deployments/{deployment}',  [DeploymentController::class, 'show']);
        });

        // ── Deploy endpoints (require 'deploy' or 'admin' / wildcard) ──
        Route::middleware('ability:deploy,admin')->group(function (): void {
            Route::post('projects/{project}/artifact',    [ProjectArtifactController::class, 'store']);
            Route::post('projects/{project}/deployments', [DeploymentController::class, 'store']);
            Route::post('servers/{server}/runtime/docker-action', [MonitoringController::class, 'dockerAction']);
            Route::get('servers/{server}/runtime/docker-logs/stream', [MonitoringController::class, 'dockerLogsStream']);
            Route::get('servers/{server}/runtime/pm2-logs/stream', [MonitoringController::class, 'pm2LogsStream']);
            Route::get('servers/{server}/runtime/journal-logs/stream', [MonitoringController::class, 'journalLogsStream']);
        });

        // ── Admin endpoints (require 'admin' / wildcard) ──
        Route::middleware('ability:admin')->group(function (): void {
            Route::post('servers/{server}/test-ssh', [ServerController::class, 'testSsh']);
            Route::post('servers', [ServerController::class, 'store']);
            Route::match(['put', 'patch'], 'servers/{server}', [ServerController::class, 'update']);
            Route::delete('servers/{server}', [ServerController::class, 'destroy']);
            Route::post('servers/{server}/alert-rules', [ServerMonitoringConfigController::class, 'alertRulesStore']);
            Route::put('servers/{server}/alert-rules/{rule}/toggle', [ServerMonitoringConfigController::class, 'alertRulesToggle']);
            Route::delete('servers/{server}/alert-rules/{rule}', [ServerMonitoringConfigController::class, 'alertRulesDestroy']);
            Route::post('servers/{server}/systemd-watches', [ServerMonitoringConfigController::class, 'systemdWatchesStore']);
            Route::put('servers/{server}/systemd-watches/{watch}/toggle', [ServerMonitoringConfigController::class, 'systemdWatchesToggle']);
            Route::delete('servers/{server}/systemd-watches/{watch}', [ServerMonitoringConfigController::class, 'systemdWatchesDestroy']);
            Route::post('servers/{server}/log-alerts', [ServerMonitoringConfigController::class, 'logAlertsStore']);
            Route::put('servers/{server}/log-alerts/{rule}/toggle', [ServerMonitoringConfigController::class, 'logAlertsToggle']);
            Route::delete('servers/{server}/log-alerts/{rule}', [ServerMonitoringConfigController::class, 'logAlertsDestroy']);
            Route::get('servers/{server}/monitoring/suggestions', [ServerMonitoringConfigController::class, 'suggestions']);
            Route::post('servers/{server}/monitoring/apply', [ServerMonitoringConfigController::class, 'apply']);
            Route::post('monitoring/uptime', [MonitoringUptimeController::class, 'store']);
            Route::match(['put', 'patch'], 'monitoring/uptime/{check}', [MonitoringUptimeController::class, 'update']);
            Route::delete('monitoring/uptime/{check}', [MonitoringUptimeController::class, 'destroy']);
            Route::post('monitoring/on-call/rotations', [OnCallController::class, 'storeRotation']);
            Route::match(['put', 'patch'], 'monitoring/on-call/rotations/{rotation}', [OnCallController::class, 'updateRotation']);
            Route::delete('monitoring/on-call/rotations/{rotation}', [OnCallController::class, 'destroyRotation']);
            Route::post('monitoring/on-call/overrides', [OnCallController::class, 'storeOverride']);
            Route::delete('monitoring/on-call/overrides/{override}', [OnCallController::class, 'destroyOverride']);
            Route::post('monitoring/status-pages', [StatusPageApiController::class, 'store']);
            Route::match(['put', 'patch'], 'monitoring/status-pages/{statusPage}', [StatusPageApiController::class, 'update']);
            Route::delete('monitoring/status-pages/{statusPage}', [StatusPageApiController::class, 'destroy']);
            Route::post('monitoring/status-pages/{statusPage}/maintenances', [StatusPageApiController::class, 'storeMaintenance']);
            Route::delete('monitoring/status-pages/{statusPage}/maintenances/{maintenance}', [StatusPageApiController::class, 'destroyMaintenance']);
            Route::post('monitoring/status-pages/{statusPage}/incidents', [StatusPageApiController::class, 'storeIncident']);
            Route::post('monitoring/status-pages/{statusPage}/incidents/{incident}/updates', [StatusPageApiController::class, 'storeIncidentUpdate']);
            Route::delete('monitoring/status-pages/{statusPage}/subscribers/{subscriber}', [StatusPageApiController::class, 'destroySubscriber']);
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
