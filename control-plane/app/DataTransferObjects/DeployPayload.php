<?php

namespace App\DataTransferObjects;

final readonly class DeployPayload
{
    /**
     * @param  list<string>          $commands
     * @param  array<string, string> $envVars
     */
    public function __construct(
        public string $deploymentId,
        public string $host,
        public int $port,
        public string $sshUser,
        public string $sshPrivateKey,
        public string $type,
        public string $deployPath,
        public array $commands,
        public string $projectName = '',
        public array $envVars = [],
        public ?string $repo = null,
        public ?string $branch = null,
        public ?string $gitDeployKey = null,
        public ?string $gitHttpToken = null,
        public ?string $fileUrl = null,
        public bool $nginxEnabled = false,
        public ?string $nginxDomain = null,
        public ?string $nginxConfig = null,
        public bool $sslEnabled = false,
        public ?string $sslEmail = null,
        public ?string $rollbackSha = null,
        public ?string $restartCommand = null,
        public bool $zeroDowntime = false,
        public int $keepReleases = 5,
        public ?string $sshKnownHosts = null,
        public bool $createDeployPathIfMissing = true,
        /** LB only: mkdir on server for Let's Encrypt HTTP-01 (not app deploy_path). */
        public ?string $nginxAcmeWebroot = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toExecutorArray(): array
    {
        $payload = [
            'deployment_id'   => $this->deploymentId,
            'host'            => $this->host,
            'port'            => $this->port,
            'ssh_user'        => $this->sshUser,
            'ssh_private_key' => $this->sshPrivateKey,
            'type'            => $this->type,
            'deploy_path'     => $this->deployPath,
            'project_name'    => $this->projectName,
            'env_vars'        => $this->envVars,
            'commands'        => $this->commands,
            'wait'            => true,
            'nginx_enabled'   => $this->nginxEnabled,
            'nginx_domain'    => $this->nginxDomain,
            'nginx_config'    => $this->nginxConfig,
            'ssl_enabled'      => $this->sslEnabled,
            'ssl_email'        => $this->sslEmail,
            'rollback_sha'     => $this->rollbackSha,
            'restart_command'  => $this->restartCommand,
            'zero_downtime'    => $this->zeroDowntime,
            'keep_releases'    => $this->keepReleases,
        ];

        if ($this->type === 'git' || $this->type === 'docker') {
            $payload['repo']   = $this->repo;
            $payload['branch'] = $this->branch;
            if ($this->gitDeployKey !== null && $this->gitDeployKey !== '') {
                $payload['git_deploy_key'] = $this->gitDeployKey;
            }
            if ($this->gitHttpToken !== null && $this->gitHttpToken !== '') {
                $payload['git_http_token'] = $this->gitHttpToken;
            }
        }

        if ($this->type === 'upload') {
            $payload['file_url'] = $this->fileUrl;
        }

        if ($this->sshKnownHosts !== null && trim($this->sshKnownHosts) !== '') {
            $payload['ssh_known_hosts'] = trim($this->sshKnownHosts);
        }

        $payload['create_deploy_path_if_missing'] = $this->createDeployPathIfMissing;

        if ($this->nginxAcmeWebroot !== null && $this->nginxAcmeWebroot !== '') {
            $payload['nginx_acme_webroot'] = $this->nginxAcmeWebroot;
        }

        return $payload;
    }
}
