<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\InAppNotification;
use App\Models\Project;
use App\Services\Executor\ExecutorClient;
use App\Services\Ssl\SslSetupService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;

/** Installs certbot if needed, issues/renews a Let's Encrypt certificate, schedules renewal. */
class IssueSslCertificateJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 420;

    public function __construct(
        public int $projectId,
        public ?int $actorId = null,
        public bool $forceRenew = false,
    ) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('ssl:'.$this->projectId))->dontRelease()->expireAfter($this->timeout + 60)];
    }

    public function handle(SslSetupService $ssl, ExecutorClient $executor): void
    {
        $project = Project::query()->with('server')->find($this->projectId);
        if (! $project || ! $project->server) {
            return;
        }

        if ($ssl->certificateNames($project) === []) {
            $this->markFailed($project, __('Add a domain name (not an IP address) before setting up SSL.'), '');

            return;
        }

        try {
            $result = $executor->exec(
                $project->server->executorSshPayload(),
                $ssl->issueScript($project, $this->forceRenew),
                360,
            );
        } catch (\Throwable $e) {
            $this->markFailed($project, __('Could not reach the server: :error', ['error' => $e->getMessage()]), '');

            return;
        }

        $output = (string) ($result['output'] ?? '').(isset($result['message']) ? "\n".$result['message'] : '');
        $parsed = $ssl->parseResult((bool) ($result['ok'] ?? false), $output);

        if (! $parsed['ok']) {
            $this->markFailed($project, (string) $parsed['error'], $output);

            return;
        }

        $expires = null;
        try {
            $expires = $parsed['expires_at'] ? Carbon::parse($parsed['expires_at']) : null;
        } catch (\Throwable) {
        }

        $project->forceFill([
            'ssl_enabled' => true, // later deploys keep the certificate in place
            'ssl_setup_status' => 'active',
            'ssl_setup_error' => null,
            'ssl_setup_log' => Str::limit($output, 20000, "\n…"),
            'ssl_expires_at' => $expires ?? $project->ssl_expires_at,
            'ssl_checked_at' => now(),
        ])->save();

        AuditLog::record($this->forceRenew ? 'ssl.certificate_renewed' : 'ssl.certificate_issued', $project, [
            'domains' => $ssl->certificateNames($project),
            'renewal' => $parsed['renewal'],
        ]);
        if ($this->actorId) {
            InAppNotification::notify($this->actorId, 'ssl.issued',
                __('HTTPS is live for :domain', ['domain' => $ssl->certificateNames($project)[0]]),
                $expires ? __('Certificate valid until :date. It renews automatically.', ['date' => $expires->toDateString()]) : null,
                route('projects.show', $project),
            );
        }
    }

    private function markFailed(Project $project, string $error, string $output): void
    {
        $project->forceFill([
            'ssl_setup_status' => 'failed',
            'ssl_setup_error' => Str::limit($error, 490),
            'ssl_setup_log' => Str::limit($output, 20000, "\n…"),
        ])->save();

        AuditLog::record('ssl.certificate_failed', $project, ['error' => Str::limit($error, 200)]);
        if ($this->actorId) {
            InAppNotification::notify($this->actorId, 'ssl.failed', __('SSL setup failed for :project', ['project' => $project->name]), $error, route('projects.show', $project));
        }
    }
}
