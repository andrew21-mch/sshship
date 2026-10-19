<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackup;
use App\Models\Project;
use App\Models\ProjectEnvVar;
use App\Models\Server;
use Illuminate\Console\Command;

class ReencryptStackPilotSecretsCommand extends Command
{
    protected $signature = 'sshship:reencrypt-secrets
                            {--dry-run : Show counts only, do not write}';

    protected $aliases = ['stackpilot:reencrypt-secrets'];

    protected $description = 'Re-save secret columns with the current encryption (sp2 + STACKPILOT_SECRETS_KEY when set)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        if ($dry) {
            $this->components->warn('Dry run — no database writes.');
        }

        $nServers = Server::query()->whereNotNull('ssh_private_key')->where('ssh_private_key', '!=', '')->count();
        $nProjectsSecrets = Project::query()->where(function ($q): void {
            $q->where(function ($q2): void {
                $q2->whereNotNull('git_deploy_key')->where('git_deploy_key', '!=', '');
            })->orWhere(function ($q2): void {
                $q2->whereNotNull('webhook_secret')->where('webhook_secret', '!=', '');
            });
        })->count();
        $nEnvVars = ProjectEnvVar::query()->whereNotNull('value')->where('value', '!=', '')->count();
        $nBackups = DatabaseBackup::query()->where(function ($q): void {
            $q->where(function ($q2): void {
                $q2->whereNotNull('db_password')->where('db_password', '!=', '');
            })->orWhere(function ($q2): void {
                $q2->whereNotNull('s3_key')->where('s3_key', '!=', '');
            })->orWhere(function ($q2): void {
                $q2->whereNotNull('s3_secret')->where('s3_secret', '!=', '');
            });
        })->count();

        $this->table(
            ['Scope', 'Rows'],
            [
                ['servers with SSH key', $nServers],
                ['projects with git/webhook secret', $nProjectsSecrets],
                ['project env vars', $nEnvVars],
                ['database backup credentials', $nBackups],
            ]
        );

        if ($dry) {
            return self::SUCCESS;
        }

        $this->reencryptServers();
        $this->reencryptProjects();
        $this->reencryptEnvVars();
        $this->reencryptBackups();

        $this->components->info('Re-encryption complete.');

        return self::SUCCESS;
    }

    private function reencryptServers(): void
    {
        Server::query()->whereNotNull('ssh_private_key')->where('ssh_private_key', '!=', '')->chunkById(100, function ($servers): void {
            foreach ($servers as $server) {
                /** @var Server $server */
                $plain = $server->ssh_private_key;
                if ($plain !== null && $plain !== '') {
                    $server->ssh_private_key = $plain;
                    $server->saveQuietly();
                }
            }
        });
    }

    private function reencryptProjects(): void
    {
        Project::query()->where(function ($q): void {
            $q->where(function ($q2): void {
                $q2->whereNotNull('git_deploy_key')->where('git_deploy_key', '!=', '');
            })->orWhere(function ($q2): void {
                $q2->whereNotNull('webhook_secret')->where('webhook_secret', '!=', '');
            });
        })->chunkById(100, function ($projects): void {
            foreach ($projects as $project) {
                /** @var Project $project */
                if ($project->git_deploy_key) {
                    $project->git_deploy_key = $project->git_deploy_key;
                }
                if ($project->webhook_secret) {
                    $project->webhook_secret = $project->webhook_secret;
                }
                $project->saveQuietly();
            }
        });
    }

    private function reencryptEnvVars(): void
    {
        ProjectEnvVar::query()->whereNotNull('value')->where('value', '!=', '')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                /** @var ProjectEnvVar $row */
                $row->value = $row->value;
                $row->saveQuietly();
            }
        });
    }

    private function reencryptBackups(): void
    {
        DatabaseBackup::query()->where(function ($q): void {
            $q->where(function ($q2): void {
                $q2->whereNotNull('db_password')->where('db_password', '!=', '');
            })->orWhere(function ($q2): void {
                $q2->whereNotNull('s3_key')->where('s3_key', '!=', '');
            })->orWhere(function ($q2): void {
                $q2->whereNotNull('s3_secret')->where('s3_secret', '!=', '');
            });
        })->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                /** @var DatabaseBackup $row */
                if ($row->db_password) {
                    $row->db_password = $row->db_password;
                }
                if ($row->s3_key) {
                    $row->s3_key = $row->s3_key;
                }
                if ($row->s3_secret) {
                    $row->s3_secret = $row->s3_secret;
                }
                $row->saveQuietly();
            }
        });
    }
}
