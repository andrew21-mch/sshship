<?php

namespace App\Services\Previews;

use App\Jobs\DestroyPreviewJob;
use App\Jobs\ExecuteDeploymentJob;
use App\Jobs\PostPreviewCommentJob;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\PreviewEnvironment;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use App\Services\PlanLimits;
use App\Services\Ssl\SudoShell;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pull-request preview environments.
 *
 * Each open PR gets its own folder, port, nginx vhost and (optionally) certificate on the project's
 * primary server, so it never touches the production checkout, process or Compose project:
 *
 *   folder   <prod dir>-previews/<slug>-pr-<n>      e.g. /var/www/myapp-previews/myapp-pr-42
 *   host     pr-<n>.<preview_domain>                e.g. pr-42.preview.example.com
 *   port     first free port in PORT_RANGE on that server, exported as $PORT
 */
class PreviewService
{
    /** Ports handed to preview apps; one per active preview on a server. */
    public const PORT_MIN = 41000;
    public const PORT_MAX = 41999;

    public const BRANCH_PATTERN = '/^(?!.*\.\.)(?!\/)[A-Za-z0-9._\/-]{1,200}$/';

    public function __construct(private readonly PreviewNginx $nginx) {}

    /** Why previews cannot run for this project right now, or null when they can. */
    public function unavailableReason(Project $project): ?string
    {
        if (! in_array($project->deployment_type, [Project::TYPE_GIT, Project::TYPE_DOCKER], true)) {
            return 'Previews need a Git or Docker project.';
        }
        $limits = PlanLimits::forProject($project);
        if ($limits->cannot('previews') || $limits->maxPreviews() < 1) {
            return 'Preview environments are not included in the '.$limits->planLabel().' plan.';
        }
        if (! $project->previews_enabled) {
            return 'Previews are turned off for this project.';
        }
        if (! is_string($project->preview_domain) || trim($project->preview_domain) === '') {
            return 'Set a preview domain first.';
        }
        if (! $project->server_id) {
            return 'Attach a server to this project first.';
        }

        return null;
    }

    /**
     * Create or update the preview for a PR and queue its deploy.
     *
     * @return array{status: string, preview: ?PreviewEnvironment}  status: queued|limit|unavailable
     */
    public function openOrUpdate(Project $project, PullRequestEvent $event, ?User $actor = null): array
    {
        if ($this->unavailableReason($project) !== null) {
            return ['status' => 'unavailable', 'preview' => null];
        }
        if (preg_match(self::BRANCH_PATTERN, $event->branch) !== 1) {
            throw new RuntimeException('Branch name is not allowed for previews.');
        }

        $max = PlanLimits::forProject($project)->maxPreviews();

        $result = DB::transaction(function () use ($project, $event, $max) {
            $preview = PreviewEnvironment::query()
                ->where('project_id', $project->id)
                ->where('provider', $event->provider)
                ->where('pr_number', $event->number)
                ->lockForUpdate()
                ->first();

            $alreadyActive = $preview?->isActive() ?? false;
            if (! $alreadyActive) {
                $active = PreviewEnvironment::query()->where('project_id', $project->id)->active()->count();
                if ($active >= $max) {
                    return ['status' => 'limit', 'preview' => null];
                }
            }

            $preview ??= new PreviewEnvironment([
                'project_id' => $project->id,
                'provider'   => $event->provider,
                'pr_number'  => $event->number,
            ]);

            $serverId = (int) $project->server_id;
            if (! $alreadyActive || ! $preview->port || $preview->server_id !== $serverId) {
                $preview->server_id = $serverId;
                $preview->port = $this->allocatePort($serverId, $preview->id);
            }

            $preview->fill([
                'title'            => Str::limit($event->title, 250, ''),
                'branch'           => $event->branch,
                'head_sha'         => $event->sha,
                'author'           => $event->author,
                'pr_url'           => $event->url,
                'hostname'         => $this->hostnameFor($project, $event->number),
                'status'           => PreviewEnvironment::STATUS_QUEUED,
                'error_message'    => null,
                'last_activity_at' => now(),
                'destroyed_at'     => null,
            ]);
            $preview->save();

            return ['status' => 'queued', 'preview' => $preview];
        });

        if ($result['status'] === 'queued') {
            $this->queueDeploy($result['preview'], $event->provider, $actor);
        }

        return $result;
    }

    public function queueDeploy(PreviewEnvironment $preview, string $trigger = 'preview', ?User $actor = null): Deployment
    {
        $preview->loadMissing('project');

        $deployment = Deployment::query()->create([
            'project_id'             => $preview->project_id,
            'server_id'              => $preview->server_id,
            'deployment_group_id'    => (string) Str::uuid(),
            'status'                 => Deployment::STATUS_QUEUED,
            'preview_environment_id' => $preview->id,
        ]);

        $preview->forceFill([
            'status'             => PreviewEnvironment::STATUS_QUEUED,
            'last_deployment_id' => $deployment->id,
            'last_activity_at'   => now(),
        ])->save();

        ExecuteDeploymentJob::dispatch($deployment->id, true);
        PostPreviewCommentJob::dispatch($preview->id);

        AuditLog::record('preview.deploy_queued', $deployment, [
            'project'   => $preview->project?->name,
            'pr_number' => $preview->pr_number,
            'branch'    => $preview->branch,
            'trigger'   => $trigger,
        ], $actor);

        return $deployment;
    }

    public function destroy(PreviewEnvironment $preview, string $reason = 'closed', ?User $actor = null): void
    {
        if ($preview->status === PreviewEnvironment::STATUS_DESTROYED) {
            return;
        }
        $preview->forceFill([
            'status'        => PreviewEnvironment::STATUS_DESTROYING,
            'error_message' => null,
        ])->save();

        DestroyPreviewJob::dispatch($preview->id);

        AuditLog::record('preview.destroy_queued', $preview, [
            'pr_number' => $preview->pr_number,
            'reason'    => $reason,
        ], $actor);
    }

    public function hostnameFor(Project $project, int $number): string
    {
        return 'pr-'.$number.'.'.strtolower(trim((string) $project->preview_domain, " .\t\n\r"));
    }

    /** Production working directory, computed exactly like the executor's Payload.WorkDir(). */
    public function productionWorkDir(Project $project): string
    {
        $base = rtrim((string) $project->deploy_path, '/');
        $slug = $project->slug();

        return str_ends_with($base, '/'.$slug) ? $base : $base.'/'.$slug;
    }

    /** Parent folder for every preview of this project: a sibling of the production folder. */
    public function previewsRoot(Project $project): string
    {
        $parent = dirname($this->productionWorkDir($project));

        return ($parent === '/' ? '' : $parent).'/'.$project->slug().'-previews';
    }

    public function workDir(PreviewEnvironment $preview): string
    {
        return $this->previewsRoot($preview->project).'/'.$preview->slug();
    }

    /**
     * Env vars written to the preview's .env. Production values only when the project opts in.
     *
     * @return array<string, string>
     */
    public function envVars(PreviewEnvironment $preview): array
    {
        $project = $preview->project;
        $env = $project->preview_inherit_env
            ? $project->envVars()->pluck('value', 'key')->map(fn ($v) => (string) $v)->all()
            : [];

        $env = array_merge($env, $project->previewEnvOverrides());

        return array_merge($env, $this->systemVars($preview), [
            // Most frameworks build absolute links from APP_URL; point it at the preview.
            'APP_URL' => (string) $preview->url(),
        ]);
    }

    /** @return array<string, string> */
    public function systemVars(PreviewEnvironment $preview): array
    {
        return [
            'PORT'                 => (string) $preview->port,
            'PREVIEW'              => 'true',
            'PREVIEW_NAME'         => $preview->slug(),
            'PREVIEW_PR_NUMBER'    => (string) $preview->pr_number,
            'PREVIEW_URL'          => (string) $preview->url(),
            // Keeps `docker compose` from reusing (and replacing) the production project.
            'COMPOSE_PROJECT_NAME' => $preview->slug(),
        ];
    }

    /** `export PORT=… PREVIEW_NAME=…` line prepended to preview build/start/stop commands. */
    public function exportLine(PreviewEnvironment $preview): string
    {
        $parts = [];
        foreach ($this->systemVars($preview) as $k => $v) {
            $parts[] = $k.'='.escapeshellarg($v);
        }

        return 'export '.implode(' ', $parts);
    }

    /** @return list<string> */
    public function buildCommands(PreviewEnvironment $preview): array
    {
        $project = $preview->project;
        $commands = $project->preview_build_commands;
        if (! is_array($commands) || $commands === []) {
            $commands = $project->build_commands ?? [];
        }

        $prefix = $this->exportLine($preview);

        return array_values(array_map(
            fn ($c) => $prefix."\n".$c,
            array_filter(array_map(fn ($c) => trim((string) $c), $commands), fn ($c) => $c !== ''),
        ));
    }

    public function startCommand(PreviewEnvironment $preview): ?string
    {
        $cmd = trim((string) $preview->project->preview_start_command);

        return $cmd === '' ? null : $this->exportLine($preview)."\n".$cmd;
    }

    public function nginxConfig(PreviewEnvironment $preview): string
    {
        return $this->nginx->render($preview, $this->workDir($preview));
    }

    /** Bash that stops the app, removes the vhost, certificate and folder. Prints SSHSHIP_PREVIEW_DESTROYED. */
    public function teardownScript(PreviewEnvironment $preview, ?Server $server): string
    {
        $project = $preview->project;
        $dir = $this->workDir($preview);
        if (preg_match('#^/[A-Za-z0-9._/-]+-previews/[a-z0-9-]+-pr-\d+$#', $dir) !== 1) {
            throw new RuntimeException('Refusing to remove an unexpected preview path.');
        }
        $site = (string) $preview->hostname;
        $name = $preview->slug();
        $stop = trim((string) $project->preview_stop_command);
        $isDocker = $project->deployment_type === Project::TYPE_DOCKER;

        $q = fn (string $v) => escapeshellarg($v);

        $script = SudoShell::header($server?->sudo_password, false)."\n";
        $script .= 'DIR='.$q($dir)."\nSITE=".$q($site)."\nNAME=".$q($name)."\n";
        $script .= "echo \"==> Removing preview \$NAME\"\n";
        $script .= "if [ -d \"\$DIR\" ]; then\n  cd \"\$DIR\"\n  ".$this->exportLine($preview)."\n";
        if ($stop !== '') {
            $script .= "  ( ".$stop."\n  ) || echo \"WARN: stop command failed\"\n";
        }
        if ($isDocker) {
            $script .= <<<'BASH'
  if docker compose version >/dev/null 2>&1; then
    docker compose -p "$NAME" down --remove-orphans --volumes || echo "WARN: docker compose down failed"
  elif [ -n "$SUDO" ]; then
    $SUDO docker compose -p "$NAME" down --remove-orphans --volumes || echo "WARN: docker compose down failed"
  fi

BASH;
        }
        $script .= "  cd /\nfi\n";
        if ($site !== '') {
            $script .= <<<'BASH'
$SUDO rm -f "/etc/nginx/sites-enabled/$SITE" "/etc/nginx/sites-available/$SITE"
if command -v nginx >/dev/null 2>&1 && $SUDO nginx -t >/dev/null 2>&1; then
  $SUDO systemctl reload nginx 2>/dev/null || $SUDO nginx -s reload 2>/dev/null || true
fi
if command -v certbot >/dev/null 2>&1; then
  $SUDO certbot delete --cert-name "$SITE" --non-interactive >/dev/null 2>&1 || true
fi

BASH;
        }
        $script .= <<<'BASH'
rm -rf -- "$DIR" 2>/dev/null || $SUDO rm -rf -- "$DIR"
if [ -e "$DIR" ]; then
  echo "SSHSHIP_ERROR=preview_dir_left"
  exit 1
fi
echo "SSHSHIP_PREVIEW_DESTROYED"

BASH;

        return $script;
    }

    private function allocatePort(int $serverId, ?int $exceptPreviewId): int
    {
        $used = PreviewEnvironment::query()
            ->where('server_id', $serverId)
            ->active()
            ->when($exceptPreviewId, fn ($q) => $q->where('id', '!=', $exceptPreviewId))
            ->whereNotNull('port')
            ->lockForUpdate()
            ->pluck('port')
            ->all();
        $used = array_flip(array_map('intval', $used));

        for ($p = self::PORT_MIN; $p <= self::PORT_MAX; $p++) {
            if (! isset($used[$p])) {
                return $p;
            }
        }

        throw new RuntimeException('No free preview ports left on this server.');
    }
}
