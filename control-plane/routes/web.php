<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Http\Controllers\Dashboard\ObservatoryHandoffController;
use App\Http\Controllers\Dashboard\AccountMonitoringController;
use App\Http\Controllers\Dashboard\ApiTokenWebController;
use App\Http\Controllers\Dashboard\AuditLogWebController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\DeploymentWebController;
use App\Http\Controllers\Dashboard\EnvVarWebController;
use App\Http\Controllers\Dashboard\ProfileWebController;
use App\Http\Controllers\Dashboard\ProjectComplianceController;
use App\Http\Controllers\Dashboard\ProjectWebController;
use App\Http\Controllers\Dashboard\ServerWebController;
use App\Http\Controllers\Dashboard\ServerGroupWebController;
use App\Http\Controllers\Dashboard\TeamWebController;
use App\Http\Controllers\Dashboard\TeamSsoWebController;
use App\Http\Controllers\Dashboard\CronJobController;
use App\Http\Controllers\Dashboard\DatabaseBackupController;
use App\Http\Controllers\Dashboard\LogViewerController;
use App\Http\Controllers\Dashboard\ProjectEnvironmentController;
use App\Http\Controllers\Dashboard\ServerAlertRuleController;
use App\Http\Controllers\Dashboard\NotificationController;
use App\Http\Controllers\Dashboard\TerminalController;
use App\Http\Controllers\Dashboard\TwoFactorController;
use App\Http\Controllers\Dashboard\BillingController;
use App\Http\Controllers\Dashboard\ServerFilesController;
use App\Http\Controllers\Dashboard\VpsOrdersController;
use App\Http\Controllers\Dashboard\ExportsController;
use App\Http\Controllers\Dashboard\LogAlertRuleController;
use App\Http\Controllers\Dashboard\MigrationWebController;
use App\Http\Controllers\Dashboard\DatabaseMigrationWebController;
use App\Http\Controllers\Dashboard\StatusPagesController;
use App\Http\Controllers\Dashboard\SupportTicketController;
use App\Http\Controllers\Dashboard\UptimeChecksController;
use App\Http\Controllers\Dashboard\StorageServiceController;
use App\Http\Controllers\Dashboard\GithubRunnerController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\SupportTicketController as AdminSupportTicketController;
use App\Http\Controllers\Admin\SupportCannedReplyController;
use App\Http\Controllers\Admin\ExecutorSettingsController;
use App\Http\Controllers\Admin\LogsController;
use App\Http\Controllers\Admin\SystemStatusController;
use App\Http\Controllers\Admin\OpenclawController;
use App\Http\Controllers\Admin\VpsResellerController;
use App\Http\Controllers\InternalArtifactController;
use App\Http\Controllers\MarketingVpsController;
use App\Http\Controllers\PublicStatusPageController;
use Illuminate\Support\Facades\Route;

// ── Language switch (works signed in or out) ─────────────────────────────────
Route::get('/locale/{locale}', [\App\Http\Controllers\LocaleController::class, 'switch'])
    ->where('locale', '[a-z]{2}')->name('locale.switch');

// ── Marketing ────────────────────────────────────────────────────────────────
Route::view('/', 'marketing.home')->name('home');
Route::view('/features', 'marketing.features')->name('features');
Route::view('/docs', 'marketing.docs')->name('docs');
Route::view('/pricing', 'marketing.pricing')->name('pricing');
Route::get('/sitemap.xml', function () {
    $urls = [
        url('/'),
        url('/features'),
        url('/docs'),
        url('/pricing'),
        url('/vps'),
        url('/contact'),
        url('/terms'),
        url('/privacy'),
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach ($urls as $u) {
        $xml .= "  <url>\n";
        $xml .= '    <loc>'.e($u)."</loc>\n";
        $xml .= '    <changefreq>weekly</changefreq>'."\n";
        $xml .= "  </url>\n";
    }
    $xml .= "</urlset>\n";

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');

Route::get('/robots.txt', function () {
    $txt = "User-agent: *\nAllow: /\n\nSitemap: ".url('/sitemap.xml')."\n";
    return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('robots');
Route::get('/vps', [MarketingVpsController::class, 'show'])->name('vps');
Route::view('/terms', 'marketing.terms')->name('terms');
Route::view('/privacy', 'marketing.privacy')->name('privacy');
Route::view('/contact', 'marketing.contact')->name('contact');

// ── Public status pages (no auth) ────────────────────────────────────────────
Route::get('/status/{slug}.csv', [PublicStatusPageController::class, 'exportCsv'])->name('status.export');
Route::get('/status/{slug}', [PublicStatusPageController::class, 'show'])->name('status.show');
Route::post('/status/{slug}/subscribe', [\App\Http\Controllers\PublicStatusSubscribeController::class, 'subscribe'])
    ->middleware('throttle:10,1')
    ->name('status.subscribe');
Route::get('/status/{slug}/confirm/{token}', [\App\Http\Controllers\PublicStatusSubscribeController::class, 'confirm'])
    ->name('status.confirm');
Route::get('/status/{slug}/unsubscribe/{token}', [\App\Http\Controllers\PublicStatusSubscribeController::class, 'unsubscribe'])
    ->name('status.unsubscribe');

// ── Auth ─────────────────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:register');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');

    Route::get('/auth/{provider}/redirect', [\App\Http\Controllers\Auth\OAuthController::class, 'redirect'])
        ->whereIn('provider', ['google', 'github'])
        ->name('oauth.redirect');
    Route::get('/auth/{provider}/callback', [\App\Http\Controllers\Auth\OAuthController::class, 'callback'])
        ->whereIn('provider', ['google', 'github'])
        ->name('oauth.callback');

    // Enterprise SSO (OIDC)
    Route::get('/sso', [SsoAuthController::class, 'prompt'])->name('sso.prompt');
    Route::post('/sso', [SsoAuthController::class, 'start'])->middleware('throttle:10,1')->name('sso.start');

    // Password reset
    Route::get('/forgot-password',        [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password',       [PasswordResetLinkController::class, 'store'])->name('password.email')->middleware('throttle:6,1');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password',        [NewPasswordController::class, 'store'])->name('password.update');
});

// SSO callback must stay outside guest middleware (IdP redirect after auth cookies may exist).
Route::get('/sso/callback', [SsoAuthController::class, 'callback'])
    ->middleware('throttle:30,1')
    ->name('sso.callback');

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')->name('logout');

// ── Email verification ────────────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/email/verify',               [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}',   [EmailVerificationController::class, 'verify'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:verification-resend')->name('verification.send');
});

// ── 2FA challenge (no full auth required — user is mid-login) ─────────────────
Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
Route::post('/two-factor/challenge', [TwoFactorController::class, 'verify'])->name('two-factor.verify')->middleware('throttle:login');

// ── 2FA management (requires auth) ───────────────────────────────────────────
Route::middleware('auth')->prefix('two-factor')->name('two-factor.')->group(function () {
    Route::get('/',        [TwoFactorController::class, 'show'])->name('show');
    Route::post('/enable', [TwoFactorController::class, 'enable'])->name('enable');
    Route::post('/disable',[TwoFactorController::class, 'disable'])->name('disable');
});

// ── Internal (signed) ────────────────────────────────────────────────────────
Route::get('/internal/artifacts/{project}', [InternalArtifactController::class, 'show'])
    ->middleware('signed')->name('executor.artifact');

// ── Team invite accept (public, but requires auth) ───────────────────────────
Route::get('/teams/invite/{token}', [TeamWebController::class, 'inviteLanding'])
    ->middleware('auth')->name('teams.invite');
Route::post('/teams/invite/{token}', [TeamWebController::class, 'acceptInvite'])
    ->middleware('auth')->name('teams.invite.accept');

// ── Dashboard (authenticated + verified) ─────────────────────────────────────
Route::middleware(['auth', 'verified', \App\Http\Middleware\EnforceWorkspaceTwoFactor::class])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/observatory/handoff', ObservatoryHandoffController::class)
        ->middleware('throttle:30,1')
        ->name('observatory.handoff');

    // Support tickets
    Route::get('/support', [SupportTicketController::class, 'index'])->name('support.index');
    Route::get('/support/create', [SupportTicketController::class, 'create'])->name('support.create');
    Route::post('/support', [SupportTicketController::class, 'store'])->name('support.store')->middleware('throttle:10,1');
    Route::get('/support/{ticket}', [SupportTicketController::class, 'show'])->name('support.show');
    Route::get('/support/{ticket}/attachments/{attachment}', [SupportTicketController::class, 'downloadAttachment'])->name('support.attachments.download');
    Route::post('/support/{ticket}/reply', [SupportTicketController::class, 'reply'])->name('support.reply')->middleware('throttle:30,1');

    // Notifications
    Route::get('/notifications/push',                 [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'show'])->name('push.show');
    Route::post('/notifications/push/subscribe',      [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::post('/notifications/push/unsubscribe',    [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::put('/notifications/push/preferences',     [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'preferences'])->name('push.preferences');
    Route::post('/notifications/push/test',           [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'test'])->middleware('throttle:6,1')->name('push.test');
    Route::delete('/notifications/push/devices/{subscription}', [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'destroy'])->name('push.devices.destroy');
    Route::get('/notifications/feed',           [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/{id}/read',     [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all',      [NotificationController::class, 'markAllRead'])->name('notifications.readAll');

    // Profile
    Route::get('/profile',          [ProfileWebController::class, 'show'])->name('profile.show');
    Route::put('/profile',          [ProfileWebController::class, 'update'])->name('profile.update');
    Route::put('/profile/theme',    [ProfileWebController::class, 'updateTheme'])->name('profile.theme');
    Route::put('/profile/password', [ProfileWebController::class, 'updatePassword'])->name('profile.password');

    // Servers
    Route::post('servers/{server}/test-ssh',        [ServerWebController::class, 'testSsh'])->name('servers.test-ssh');
    Route::put('servers/{server}/group',            [ServerWebController::class, 'updateGroup'])->name('servers.group');
    Route::get('servers/{server}/import',          [ServerWebController::class, 'import'])->name('servers.import');
    Route::post('servers/{server}/import',         [ServerWebController::class, 'importStore'])->name('servers.import.store');
    Route::get('servers/{server}/discover-apps.json', [ServerWebController::class, 'discoverApps'])->name('servers.discover-apps');
    Route::get('servers/{server}/inspect-app.json', [ServerWebController::class, 'inspectApp'])->name('servers.inspect-app');
    Route::get('servers/{server}/nginx-sites.json', [ServerWebController::class, 'nginxSitesJson'])->name('servers.nginx-sites');
    Route::get('servers/{server}/suggest-port.json', [ServerWebController::class, 'suggestPortJson'])->name('servers.suggest-port');
    Route::post('servers/{server}/collect-metrics', [ServerWebController::class, 'collectMetrics'])->name('servers.collect-metrics')->middleware('plan:metrics');
    Route::get('servers/{server}/metrics.json',     [ServerWebController::class, 'metricsJson'])->name('servers.metrics-json')->middleware('plan:metrics');
    Route::resource('servers', ServerWebController::class);

    Route::post('server-groups', [ServerGroupWebController::class, 'store'])->name('server-groups.store');
    Route::put('server-groups/{server_group}', [ServerGroupWebController::class, 'update'])->name('server-groups.update');
    Route::delete('server-groups/{server_group}', [ServerGroupWebController::class, 'destroy'])->name('server-groups.destroy');

    // Status pages (monitoring)
    Route::middleware('plan:status_pages')->group(function () {
        Route::get('status-pages', [StatusPagesController::class, 'index'])->name('status-pages.index');
        Route::get('status-pages/create', [StatusPagesController::class, 'create'])->name('status-pages.create');
        Route::post('status-pages', [StatusPagesController::class, 'store'])->name('status-pages.store');
        Route::get('status-pages/{status_page}/edit', [StatusPagesController::class, 'edit'])->name('status-pages.edit');
        Route::put('status-pages/{status_page}', [StatusPagesController::class, 'update'])->name('status-pages.update');
        Route::delete('status-pages/{status_page}', [StatusPagesController::class, 'destroy'])->name('status-pages.destroy');
    });

    // Projects
    Route::get('projects',              [ProjectWebController::class, 'index'])->name('projects.index');
    Route::get('projects/create',       [ProjectWebController::class, 'create'])->name('projects.create');
    Route::post('projects',             [ProjectWebController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}',    [ProjectWebController::class, 'show'])->name('projects.show');
    Route::get('projects/{project}/edit', [ProjectWebController::class, 'edit'])->name('projects.edit');
    Route::put('projects/{project}',    [ProjectWebController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project}', [ProjectWebController::class, 'destroy'])->name('projects.destroy');

    // Deploy + health check AJAX
    Route::get('projects/{project}/deploy-path-check', [ProjectWebController::class, 'deployPathCheck'])->name('projects.deploy-path-check');
    Route::post('projects/{project}/deploy',        [ProjectWebController::class, 'deploy'])->name('projects.deploy');
    Route::post('projects/{project}/health-check',  [ProjectWebController::class, 'healthCheck'])->name('projects.health-check');

    // Deployments
    Route::get('deployments', [DeploymentWebController::class, 'index'])->name('deployments.index');
    Route::get('projects/{project}/deployments/{deployment}',        [DeploymentWebController::class, 'show'])->name('deployments.show');
    Route::get('projects/{project}/deployments/{deployment}/status', [DeploymentWebController::class, 'status'])->name('deployments.status');
    Route::get('projects/{project}/deployments/{deployment}/stream', [DeploymentWebController::class, 'stream'])->name('deployments.stream');
    Route::post('projects/{project}/deployments/{deployment}/rollback', [DeploymentWebController::class, 'rollback'])->name('deployments.rollback')->middleware('plan:rollback');

    // Migrations (pro+)
    Route::middleware('plan:migration')->group(function () {
        Route::get('projects/{project}/migrations/create', [MigrationWebController::class, 'create'])->name('migrations.create');
        Route::get('projects/{project}/migrations/discover-paths.json', [MigrationWebController::class, 'discoverPaths'])->name('migrations.discover-paths');
            Route::get('projects/{project}/migrations', [MigrationWebController::class, 'index'])->name('migrations.index');
        Route::post('projects/{project}/migrations', [MigrationWebController::class, 'store'])->name('migrations.store');
        Route::get('projects/{project}/migrations/{migration}', [MigrationWebController::class, 'show'])->name('migrations.show');

        // Global database migrations (not project-scoped)
        Route::middleware('feature:db_migrations')->group(function () {
            Route::get('db-migrations', [DatabaseMigrationWebController::class, 'index'])->name('db-migrations.index');
            Route::get('db-migrations/create', [DatabaseMigrationWebController::class, 'create'])->name('db-migrations.create');
            Route::post('db-migrations', [DatabaseMigrationWebController::class, 'store'])->name('db-migrations.store');
            Route::get('db-migrations/{dbMigration}', [DatabaseMigrationWebController::class, 'show'])->name('db-migrations.show');
        });
        Route::get('servers/{server}/databases.json', [DatabaseMigrationWebController::class, 'listDatabases'])->name('servers.databases');
    });

    // Cron jobs (starter+)
    Route::middleware('plan:cron_jobs')->group(function () {
        Route::get( 'projects/{project}/cron-jobs',                          [CronJobController::class, 'index'])->name('cron-jobs.index');
        Route::post('projects/{project}/cron-jobs',                          [CronJobController::class, 'store'])->name('cron-jobs.store');
        Route::put( 'projects/{project}/cron-jobs/{cronJob}',               [CronJobController::class, 'update'])->name('cron-jobs.update');
        Route::delete('projects/{project}/cron-jobs/{cronJob}',             [CronJobController::class, 'destroy'])->name('cron-jobs.destroy');
        Route::post('projects/{project}/cron-jobs/{cronJob}/run-now',       [CronJobController::class, 'runNow'])->name('cron-jobs.run-now');
    });

    // Environments (pro+)
    Route::middleware('plan:environments')->group(function () {
        Route::get(   'projects/{project}/environments',                      [ProjectEnvironmentController::class, 'index'])->name('environments.index');
        Route::post(  'projects/{project}/environments',                      [ProjectEnvironmentController::class, 'store'])->name('environments.store');
        Route::put(   'projects/{project}/environments/{environment}',        [ProjectEnvironmentController::class, 'update'])->name('environments.update');
        Route::delete('projects/{project}/environments/{environment}',        [ProjectEnvironmentController::class, 'destroy'])->name('environments.destroy');
        Route::post(  'projects/{project}/environments/{environment}/deploy', [ProjectEnvironmentController::class, 'deploy'])->name('environments.deploy');
    });

    // Pull-request preview environments (starter+; how many run at once depends on the plan)
    Route::middleware('plan:previews')->group(function () {
        Route::get(   'projects/{project}/previews',                     [\App\Http\Controllers\Dashboard\PreviewEnvironmentController::class, 'index'])->name('previews.index');
        Route::put(   'projects/{project}/previews/settings',            [\App\Http\Controllers\Dashboard\PreviewEnvironmentController::class, 'update'])->name('previews.settings');
        Route::post(  'projects/{project}/previews/{preview}/redeploy',  [\App\Http\Controllers\Dashboard\PreviewEnvironmentController::class, 'redeploy'])->name('previews.redeploy');
        Route::delete('projects/{project}/previews/{preview}',           [\App\Http\Controllers\Dashboard\PreviewEnvironmentController::class, 'destroy'])->name('previews.destroy');
    });

    // Object storage (pro+)
    Route::middleware(['feature:object_storage', 'plan:object_storage'])->group(function () {
        Route::get(   'storage',                                                    [StorageServiceController::class, 'index'])->name('storage.index');
        Route::get(   'storage/create',                                             [StorageServiceController::class, 'create'])->name('storage.create');
        Route::post(  'storage',                                                    [StorageServiceController::class, 'store'])->name('storage.store');
        Route::get(   'storage/{storageService}',                                   [StorageServiceController::class, 'show'])->name('storage.show');
        Route::post(  'storage/{storageService}/reprovision',                       [StorageServiceController::class, 'reprovision'])->name('storage.reprovision');
        Route::delete('storage/{storageService}',                                   [StorageServiceController::class, 'destroy'])->name('storage.destroy');
        Route::post(  'storage/{storageService}/buckets',                           [StorageServiceController::class, 'bucketsStore'])->name('storage.buckets.store');
        Route::delete('storage/{storageService}/buckets/{bucket}',                  [StorageServiceController::class, 'bucketsDestroy'])->name('storage.buckets.destroy');
    });

    // GitHub Actions self-hosted runners (pro+)
    Route::middleware(['feature:github_runners', 'plan:github_runners'])->group(function () {
        Route::get(   'runners',                                      [GithubRunnerController::class, 'index'])->name('runners.index');
        Route::get(   'runners/create',                               [GithubRunnerController::class, 'create'])->name('runners.create');
        Route::post(  'runners',                                      [GithubRunnerController::class, 'store'])->name('runners.store');
        Route::get(   'runners/{githubRunner}',                       [GithubRunnerController::class, 'show'])->name('runners.show');
        Route::post(  'runners/{githubRunner}/reprovision',           [GithubRunnerController::class, 'reprovision'])->name('runners.reprovision');
        Route::delete('runners/{githubRunner}',                       [GithubRunnerController::class, 'destroy'])->name('runners.destroy');
    });

    // Database backups (pro+)
    Route::middleware('plan:db_backups')->group(function () {
        Route::get(   'projects/{project}/backups',                           [DatabaseBackupController::class, 'index'])->name('backups.index');
        Route::post(  'projects/{project}/backups',                           [DatabaseBackupController::class, 'store'])->name('backups.store');
        Route::put(   'projects/{project}/backups/{backup}',                  [DatabaseBackupController::class, 'update'])->name('backups.update');
        Route::delete('projects/{project}/backups/{backup}',                  [DatabaseBackupController::class, 'destroy'])->name('backups.destroy');
        Route::post(  'projects/{project}/backups/{backup}/run-now',          [DatabaseBackupController::class, 'runNow'])->name('backups.run-now');
        Route::get(   'projects/{project}/backups/{backup}/files',            [DatabaseBackupController::class, 'files'])->name('backups.files');
        Route::get(   'projects/{project}/backups/{backup}/files/download',  [DatabaseBackupController::class, 'downloadFile'])->name('backups.files.download');
        Route::delete('projects/{project}/backups/{backup}/files',           [DatabaseBackupController::class, 'deleteFile'])->name('backups.files.destroy');
        Route::get(   'projects/{project}/backups/containers.json',          [DatabaseBackupController::class, 'projectDockerContainers'])->name('backups.containers');
        Route::get(   'projects/{project}/backups/container-env.json',     [DatabaseBackupController::class, 'projectDockerContainerEnv'])->name('backups.container-env');
        Route::get(   'servers/{server}/backups',                            [DatabaseBackupController::class, 'serverIndex'])->name('servers.backups.index');
        Route::post(  'servers/{server}/backups',                            [DatabaseBackupController::class, 'serverStore'])->name('servers.backups.store');
        Route::put(   'servers/{server}/backups/{backup}',                   [DatabaseBackupController::class, 'serverUpdate'])->name('servers.backups.update');
        Route::delete('servers/{server}/backups/{backup}',                   [DatabaseBackupController::class, 'serverDestroy'])->name('servers.backups.destroy');
        Route::post(  'servers/{server}/backups/{backup}/run-now',           [DatabaseBackupController::class, 'serverRunNow'])->name('servers.backups.run-now');
        Route::get(   'servers/{server}/backups/{backup}/files',             [DatabaseBackupController::class, 'serverFiles'])->name('servers.backups.files');
        Route::get(   'servers/{server}/backups/{backup}/files/download',    [DatabaseBackupController::class, 'serverDownloadFile'])->name('servers.backups.files.download');
        Route::delete('servers/{server}/backups/{backup}/files',             [DatabaseBackupController::class, 'serverDeleteFile'])->name('servers.backups.files.destroy');
        Route::get(   'servers/{server}/backups/containers.json',            [DatabaseBackupController::class, 'serverDockerContainers'])->name('servers.backups.containers');
        Route::get(   'servers/{server}/backups/container-env.json',       [DatabaseBackupController::class, 'serverDockerContainerEnv'])->name('servers.backups.container-env');
    });

    // Compliance scanning (pro+)
    Route::middleware('plan:compliance_scanning')->group(function () {
        Route::get( 'projects/{project}/compliance',                [ProjectComplianceController::class, 'index'])->name('projects.compliance.index');
        Route::post('projects/{project}/compliance/run',            [ProjectComplianceController::class, 'run'])->name('projects.compliance.run');
        Route::get( 'projects/{project}/compliance/scans/{scan}',   [ProjectComplianceController::class, 'show'])->name('projects.compliance.show');
        Route::get( 'projects/{project}/compliance/scans/{scan}/report',      [ProjectComplianceController::class, 'reportHtml'])->name('projects.compliance.report.html');
        Route::get( 'projects/{project}/compliance/scans/{scan}/report.pdf',  [ProjectComplianceController::class, 'reportPdf'])->name('projects.compliance.report.pdf');
        Route::get( 'projects/{project}/compliance/{scan}.json',    [ProjectComplianceController::class, 'exportJson'])->name('projects.compliance.export');
    });

    // SSL check / renew
    Route::post(  'projects/{project}/ssl/check',                             [\App\Http\Controllers\Dashboard\SslController::class, 'check'])->name('ssl.check');
    Route::post(  'projects/{project}/ssl/renew',                             [\App\Http\Controllers\Dashboard\SslController::class, 'renew'])->name('ssl.renew');
    Route::post(  'servers/{server}/domains/scan',                           [\App\Http\Controllers\Dashboard\ServerDomainsController::class, 'scan'])->name('servers.domains.scan')->middleware('throttle:12,1');
    Route::put(   'servers/{server}/sudo-password',                          [\App\Http\Controllers\Dashboard\ServerDomainsController::class, 'sudoPassword'])->name('servers.sudo-password')->middleware('throttle:10,1');
    Route::post(  'servers/{server}/domains',                                [\App\Http\Controllers\Dashboard\ServerDomainsController::class, 'add'])->name('servers.domains.add')->middleware('throttle:10,1');
    Route::delete('server-certificates/{serverCertificate}',                  [\App\Http\Controllers\Dashboard\ServerDomainsController::class, 'destroyCertificate'])->name('server-certificates.destroy')->middleware('throttle:20,1');
    Route::post(  'server-domains/{serverDomain}/https',                      [\App\Http\Controllers\Dashboard\ServerDomainsController::class, 'enable'])->name('server-domains.enable')->middleware('throttle:10,1');
    Route::post(  'server-domains/{serverDomain}/renew',                      [\App\Http\Controllers\Dashboard\ServerDomainsController::class, 'renew'])->name('server-domains.renew')->middleware('throttle:10,1');
    Route::get(   'server-domains/{serverDomain}',                            [\App\Http\Controllers\Dashboard\ServerDomainsController::class, 'status'])->name('server-domains.status');
    Route::get(   'domains',                                                 [\App\Http\Controllers\Dashboard\DomainsController::class, 'index'])->name('domains.index');
    Route::post(  'projects/{project}/ssl/dns-check',                         [\App\Http\Controllers\Dashboard\SslController::class, 'dnsCheck'])->name('ssl.dns-check')->middleware('throttle:30,1');
    Route::post(  'projects/{project}/ssl/setup',                             [\App\Http\Controllers\Dashboard\SslController::class, 'setup'])->name('ssl.setup')->middleware('throttle:10,1');
    Route::get(   'projects/{project}/ssl/status',                            [\App\Http\Controllers\Dashboard\SslController::class, 'status'])->name('ssl.status');

    // Project clone
    Route::post(  'projects/{project}/clone',                                 [\App\Http\Controllers\Dashboard\ProjectWebController::class, 'clone'])->name('projects.clone');

    // Server alert rules (starter+)
    Route::middleware('plan:alerts')->group(function () {
        Route::post(  'servers/{server}/alerts',                              [ServerAlertRuleController::class, 'store'])->name('alerts.store');
        Route::put(   'servers/{server}/alerts/{rule}/toggle',                [ServerAlertRuleController::class, 'update'])->name('alerts.toggle');
        Route::delete('servers/{server}/alerts/{rule}',                       [ServerAlertRuleController::class, 'destroy'])->name('alerts.destroy');
    });

    // Monitoring setup (scan + suggest + apply) — Starter+ metrics/alerts; Docker/PM2 suggestions need Pro
    Route::get( 'servers/{server}/monitoring/suggestions.json', [\App\Http\Controllers\Dashboard\ServerMonitoringSetupController::class, 'suggestions'])->name('servers.monitoring.suggestions');
    Route::post('servers/{server}/monitoring/apply',            [\App\Http\Controllers\Dashboard\ServerMonitoringSetupController::class, 'apply'])->name('servers.monitoring.apply');

    // Exports
    Route::get('exports/servers/{server}/metrics.csv', [ExportsController::class, 'serverMetricsCsv'])->name('exports.server-metrics');

    // SSH Terminal (starter+)
    Route::middleware('plan:ssh_terminal')->group(function () {
        Route::get(   'servers/{server}/terminal',                            [TerminalController::class, 'show'])->name('servers.terminal');
        Route::post(  'servers/{server}/terminal/token',                      [TerminalController::class, 'token'])->name('servers.terminal.token');
        Route::post(  'servers/{server}/quick-command',                      [ServerWebController::class, 'quickCommand'])->name('servers.quick-command');
        Route::get(   'servers/{server}/reset',                            [ServerWebController::class, 'reset'])->name('servers.reset');
        Route::post(  'servers/{server}/reset',                            [ServerWebController::class, 'resetRun'])->name('servers.reset.run');
        Route::post(  'projects/{project}/clear-deploy',                  [ProjectWebController::class, 'clearDeployDirectory'])->name('projects.clear-deploy');
    });

    // Docker / systemd / log-pattern alerts (pro+)
    Route::middleware('plan:docker_monitoring')->group(function () {
        Route::get(   'servers/{server}/docker/containers.json',               [ServerWebController::class, 'dockerContainersJson'])->name('servers.docker.containers');
        Route::post(  'servers/{server}/docker/action',                        [ServerWebController::class, 'dockerAction'])->name('servers.docker.action');
        Route::get(   'servers/{server}/docker/logs.json',                     [ServerWebController::class, 'dockerLogsJson'])->name('servers.docker.logs');
        Route::get(   'servers/{server}/docker/stats.json',                    [ServerWebController::class, 'dockerStatsJson'])->name('servers.docker.stats');
        Route::get(   'servers/{server}/docker/logs.stream',                   [ServerWebController::class, 'dockerLogsStream'])->name('servers.docker.logs.stream');
        Route::get(   'servers/{server}/docker/logs.txt',                      [ServerWebController::class, 'dockerLogsDownload'])->name('servers.docker.logs.download');
        Route::get(   'servers/{server}/pm2/processes.json',                   [ServerWebController::class, 'pm2ProcessesJson'])->name('servers.pm2.processes');
        Route::get(   'servers/{server}/pm2/logs.json',                          [ServerWebController::class, 'pm2LogsJson'])->name('servers.pm2.logs');
        Route::get(   'servers/{server}/pm2/logs.stream',                      [ServerWebController::class, 'pm2LogsStream'])->name('servers.pm2.logs.stream');
        Route::get(   'servers/{server}/pm2/logs.txt',                           [ServerWebController::class, 'pm2LogsDownload'])->name('servers.pm2.logs.download');
        Route::get(   'servers/{server}/systemd/services.json',                [ServerWebController::class, 'systemdServicesJson'])->name('servers.systemd.services');
        Route::get(   'servers/{server}/systemd/journal.json',                 [ServerWebController::class, 'systemdJournalJson'])->name('servers.systemd.journal');
        Route::get(   'servers/{server}/systemd/journal.stream',               [ServerWebController::class, 'systemdJournalStream'])->name('servers.systemd.journal.stream');
        Route::get(   'servers/{server}/systemd/journal.txt',                  [ServerWebController::class, 'systemdJournalDownload'])->name('servers.systemd.journal.download');
        Route::post(  'servers/{server}/systemd/watches',                      [\App\Http\Controllers\Dashboard\SystemdWatchController::class, 'store'])->name('servers.systemd.watches.store');
        Route::put(   'servers/{server}/systemd/watches/{watch}/toggle',       [\App\Http\Controllers\Dashboard\SystemdWatchController::class, 'toggle'])->name('servers.systemd.watches.toggle');
        Route::delete('servers/{server}/systemd/watches/{watch}',              [\App\Http\Controllers\Dashboard\SystemdWatchController::class, 'destroy'])->name('servers.systemd.watches.destroy');
        Route::post(  'servers/{server}/log-alerts',                           [LogAlertRuleController::class, 'store'])->name('log-alerts.store');
        Route::put(   'servers/{server}/log-alerts/{rule}/toggle',             [LogAlertRuleController::class, 'toggle'])->name('log-alerts.toggle');
        Route::delete('servers/{server}/log-alerts/{rule}',                    [LogAlertRuleController::class, 'destroy'])->name('log-alerts.destroy');
    });

    // Remote file browser (pro+)
    Route::middleware('plan:server_files')->group(function () {
        Route::get(   'servers/{server}/files',                              [ServerFilesController::class, 'index'])->name('servers.files');
        Route::get(   'servers/{server}/files/list',                         [ServerFilesController::class, 'list'])->name('servers.files.list');
        Route::get(   'servers/{server}/files/read',                         [ServerFilesController::class, 'read'])->name('servers.files.read');
        Route::get(   'servers/{server}/files/download',                     [ServerFilesController::class, 'download'])->name('servers.files.download');
        Route::post(  'servers/{server}/files/write',                        [ServerFilesController::class, 'write'])->name('servers.files.write');
        Route::post(  'servers/{server}/files/upload',                       [ServerFilesController::class, 'upload'])->name('servers.files.upload');
        Route::post(  'servers/{server}/files/mkdir',                       [ServerFilesController::class, 'mkdir'])->name('servers.files.mkdir');
        Route::post(  'servers/{server}/files/delete',                      [ServerFilesController::class, 'destroy'])->name('servers.files.delete');
        Route::post(  'servers/{server}/files/rename',                      [ServerFilesController::class, 'rename'])->name('servers.files.rename');
    });

    // Log viewer (starter+)
    Route::middleware('plan:log_viewer')->group(function () {
        Route::get(   'servers/{server}/logs',                                [LogViewerController::class, 'show'])->name('servers.logs');
        Route::get(   'servers/{server}/logs/stream',                         [LogViewerController::class, 'stream'])->name('servers.logs.stream');
    });

    // Env vars AJAX
    Route::post('projects/{project}/env-vars',               [EnvVarWebController::class, 'store'])->name('env-vars.store');
    Route::put('projects/{project}/env-vars/{envVar}',       [EnvVarWebController::class, 'update'])->name('env-vars.update');
    Route::delete('projects/{project}/env-vars/{envVar}',    [EnvVarWebController::class, 'destroy'])->name('env-vars.destroy');
    Route::post('projects/{project}/env-vars/import',        [EnvVarWebController::class, 'importFromServer'])->name('env-vars.import');

    // Teams (pro+)
    Route::middleware('plan:teams')->group(function () {
        Route::resource('teams', TeamWebController::class)->only(['index', 'create', 'store', 'show', 'update']);
        Route::post('teams/{team}/invite',             [TeamWebController::class, 'invite'])->name('teams.invite-member');
        Route::delete('teams/{team}/members/{member}', [TeamWebController::class, 'removeMember'])->name('teams.remove-member');
        Route::post('teams/{team}/switch',             [TeamWebController::class, 'switchTeam'])->name('teams.switch');

        // Enterprise SSO (Business+)
        Route::get('teams/{team}/sso', [TeamSsoWebController::class, 'edit'])->name('teams.sso.edit');
        Route::post('teams/{team}/sso', [TeamSsoWebController::class, 'store'])->name('teams.sso.store');
        Route::put('teams/{team}/sso', [TeamSsoWebController::class, 'update'])->name('teams.sso.update');
        Route::put('teams/{team}/sso/policy', [TeamSsoWebController::class, 'updatePolicy'])->name('teams.sso.policy');
        Route::post('teams/{team}/sso/test', [TeamSsoWebController::class, 'test'])->name('teams.sso.test');
        Route::delete('teams/{team}/sso', [TeamSsoWebController::class, 'destroy'])->name('teams.sso.destroy');
    });

    // API tokens (starter+)
    Route::middleware('plan:api_tokens')->group(function () {
        Route::get('settings/tokens',            [ApiTokenWebController::class, 'index'])->name('tokens.index');
        Route::post('settings/tokens',           [ApiTokenWebController::class, 'store'])->name('tokens.store');
        Route::delete('settings/tokens/{id}',    [ApiTokenWebController::class, 'destroy'])->name('tokens.destroy');
    });

    // Audit log (pro+); CSV export (business+)
    Route::get('audit', [AuditLogWebController::class, 'index'])->name('audit.index')->middleware('plan:audit_log');
    Route::get('audit/export', [AuditLogWebController::class, 'export'])
        ->name('audit.export')
        ->middleware(['plan:audit_log', 'plan:audit_export']);

    // Billing
    Route::prefix('billing')->name('billing.')->group(function () {
        Route::get('/',                                              [BillingController::class, 'index'])->name('index');
        Route::get('/payments',                                      [BillingController::class, 'payments'])->name('payments');
        Route::get('/payments/{payment}/receipt',                    [BillingController::class, 'receipt'])->name('payments.receipt');
        Route::get('/quick/{plan}/{interval?}',                       [BillingController::class, 'quickCheckout'])->name('quick');
        Route::get('/checkout/{team}/{plan}/{interval}',             [BillingController::class, 'checkout'])->name('checkout');
        Route::post('/checkout/{team}/{plan}/{interval}',            [BillingController::class, 'checkoutStart'])->name('checkout.start');
        Route::get('/success',                                       [BillingController::class, 'success'])->name('success');
        Route::get('/portal/{team}',                                 [BillingController::class, 'portal'])->name('portal');
        Route::put('/{team}/reminders',                              [BillingController::class, 'updateReminders'])->name('reminders');
    });

    // VPS reseller orders (optional feature)
    Route::prefix('vps-orders')->name('vps-orders.')->group(function () {
        Route::get('/', [VpsOrdersController::class, 'index'])->name('index');
        Route::get('/buy', [VpsOrdersController::class, 'create'])->name('create');
        Route::post('/buy', [VpsOrdersController::class, 'store'])->name('store');
        Route::get('/success', [VpsOrdersController::class, 'success'])->name('success');
    });

    // Account-wide monitoring overview + bulk defaults
    Route::get('/monitoring', [AccountMonitoringController::class, 'index'])->name('monitoring.index');
    Route::post('/monitoring/apply', [AccountMonitoringController::class, 'apply'])->name('monitoring.apply');
    Route::put('/monitoring/alert-email', [AccountMonitoringController::class, 'updateAlertEmail'])->name('monitoring.alert-email');
    Route::put('/monitoring/phone-chat', [AccountMonitoringController::class, 'updatePhoneChat'])->name('monitoring.phone-chat');
    Route::get('/monitoring/telegram/connect', [AccountMonitoringController::class, 'connectTelegram'])->name('monitoring.telegram.connect');
    Route::delete('/monitoring/telegram', [AccountMonitoringController::class, 'disconnectTelegram'])->name('monitoring.telegram.disconnect');

    // Uptime checks
    Route::prefix('uptime')->name('uptime.')->group(function () {
        Route::get('/', [UptimeChecksController::class, 'index'])->name('index');
        Route::get('/create', [UptimeChecksController::class, 'create'])->name('create');
        Route::post('/', [UptimeChecksController::class, 'store'])->name('store');
        Route::get('/{check}/edit', [UptimeChecksController::class, 'edit'])->name('edit');
        Route::put('/{check}', [UptimeChecksController::class, 'update'])->name('update');
        Route::delete('/{check}', [UptimeChecksController::class, 'destroy'])->name('destroy');
        Route::get('/{check}', [UptimeChecksController::class, 'show'])->name('show');
    });
});

// ── Stripe webhook (no auth — verified by signature) ─────────────────────────
Route::post('/stripe/webhook', [\App\Http\Controllers\StripeWebhookController::class, 'handleWebhook']);

// ── Local payment webhooks (CSRF-exempt; status is always re-fetched from the provider API) ──
// Service worker hands over a rotated push subscription. Knowing the old endpoint (a secret
// capability URL) is the proof of ownership, so this works even after the session expired.
Route::post('/notifications/push/resubscribe', [\App\Http\Controllers\Dashboard\PushSubscriptionController::class, 'resubscribe'])
    ->middleware('throttle:10,1')->name('push.resubscribe');

Route::middleware('throttle:120,1')->group(function () {
    Route::post('/webhooks/tranzak', [\App\Http\Controllers\PaymentWebhookController::class, 'tranzak'])->name('webhooks.tranzak');
    Route::post('/webhooks/pawapay', [\App\Http\Controllers\PaymentWebhookController::class, 'pawapay'])->name('webhooks.pawapay');
    Route::post('/webhooks/dlocal', [\App\Http\Controllers\PaymentWebhookController::class, 'dlocal'])->name('webhooks.dlocal');
    Route::post('/webhooks/telegram', [\App\Http\Controllers\TelegramWebhookController::class, 'handle'])->name('webhooks.telegram');
});

// ── Admin panel ───────────────────────────────────────────────────────────────
Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/',                             [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/system',                       [SystemStatusController::class, 'index'])->name('system');
    Route::get('/logs',                         [LogsController::class, 'index'])->name('logs');
    Route::get('/executor-settings',            [ExecutorSettingsController::class, 'edit'])->name('executor-settings.edit');
    Route::post('/executor-settings',           [ExecutorSettingsController::class, 'update'])->name('executor-settings.update');
    Route::get('/vps-reseller',                 [VpsResellerController::class, 'edit'])->name('vps-reseller.edit');
    Route::post('/vps-reseller',                [VpsResellerController::class, 'update'])->name('vps-reseller.update');
    Route::get('/openclaw',                     [OpenclawController::class, 'edit'])->name('openclaw.edit');
    Route::post('/openclaw',                    [OpenclawController::class, 'update'])->name('openclaw.update');
    Route::get('/users',                        [AdminController::class, 'users'])->name('users');
    Route::get('/users/{user}',                 [AdminController::class, 'userShow'])->name('users.show');
    Route::post('/users/{user}/plan',           [AdminController::class, 'updatePlan'])->name('users.plan');
    Route::post('/users/{user}/admin-toggle',   [AdminController::class, 'toggleAdmin'])->name('users.admin-toggle');
    Route::post('/users/{user}/two-factor-reset', [AdminController::class, 'resetTwoFactor'])->name('users.two-factor-reset')->middleware('throttle:10,1');
    Route::delete('/users/{user}',              [AdminController::class, 'destroyUser'])->name('users.destroy');

    Route::get('/support-tickets', [AdminSupportTicketController::class, 'index'])->name('support-tickets.index');
    Route::get('/support-tickets/{support_ticket}', [AdminSupportTicketController::class, 'show'])->name('support-tickets.show');
    Route::get('/support-tickets/{support_ticket}/attachments/{attachment}', [AdminSupportTicketController::class, 'downloadAttachment'])->name('support-tickets.attachments.download');
    Route::post('/support-tickets/{support_ticket}/reply', [AdminSupportTicketController::class, 'reply'])->name('support-tickets.reply')->middleware('throttle:60,1');
    Route::post('/support-tickets/{support_ticket}/meta', [AdminSupportTicketController::class, 'updateMeta'])->name('support-tickets.meta');
    Route::post('/support-tickets/{support_ticket}/close', [AdminSupportTicketController::class, 'close'])->name('support-tickets.close');
    Route::post('/support-tickets/{support_ticket}/reopen', [AdminSupportTicketController::class, 'reopen'])->name('support-tickets.reopen');

    // Canned replies
    Route::get('/support-canned', [SupportCannedReplyController::class, 'index'])->name('support-canned.index');
    Route::post('/support-canned', [SupportCannedReplyController::class, 'store'])->name('support-canned.store');
    Route::delete('/support-canned/{supportCannedReply}', [SupportCannedReplyController::class, 'destroy'])->name('support-canned.destroy');
});
