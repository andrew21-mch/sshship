<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use App\Services\LoadBalancerNginxBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoadBalancerNginxBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_builds_upstream_with_backends_and_proxy_hardening(): void
    {
        $user = User::factory()->create();
        $primary = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'edge',
            'host'            => '10.0.0.1',
            'port'            => 22,
            'ssh_user'        => 'deploy',
            'ssh_private_key' => 'fake-key-material',
        ]);
        $backend = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'app1',
            'host'            => '10.0.0.2',
            'port'            => 22,
            'ssh_user'        => 'deploy',
            'ssh_private_key' => 'fake-key-material',
        ]);

        $project = Project::query()->create([
            'user_id'                   => $user->id,
            'server_id'                 => $primary->id,
            'name'                      => 'api',
            'deployment_type'           => Project::TYPE_GIT,
            'repo_url'                  => 'https://example.com/x.git',
            'branch'                    => 'main',
            'deploy_path'               => '/var/www/api',
            'build_commands'            => [],
            'nginx_domain'              => 'api.example.com',
            'load_balance_enabled'      => true,
            'load_balance_backend_port' => 8080,
            'load_balance_sticky'       => false,
        ]);
        $project->servers()->attach($backend->id, ['is_primary' => false]);

        $project->refresh();
        $primary->refresh();
        $backend->refresh();

        $builder = new LoadBalancerNginxBuilder;
        $config  = $builder->buildForEntryServer($project, $primary);

        $this->assertStringContainsString('upstream stackpilot_p'.$project->id.'_backends', $config);
        $this->assertStringContainsString('server 10.0.0.2:8080 max_fails=3 fail_timeout=30s;', $config);
        $this->assertStringNotContainsString('10.0.0.1:8080', $config);
        $this->assertStringContainsString('proxy_set_header Connection $http_connection;', $config);
        $this->assertStringContainsString('proxy_next_upstream error timeout http_502 http_503 http_504;', $config);
        $this->assertStringContainsString('proxy_read_timeout 300s;', $config);
        $this->assertStringContainsString('proxy_buffering off;', $config);
        $this->assertStringNotContainsString('.well-known/acme-challenge', $config);
        $this->assertStringNotContainsString('listen 443 ssl', $config);
    }

    public function test_ssl_enabled_adds_acme_location_on_port_80(): void
    {
        $user = User::factory()->create();
        $primary = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'edge',
            'host'            => '10.0.0.1',
            'port'            => 22,
            'ssh_user'        => 'deploy',
            'ssh_private_key' => 'fake-key-material',
        ]);
        $backend = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'app1',
            'host'            => '10.0.0.2',
            'port'            => 22,
            'ssh_user'        => 'deploy',
            'ssh_private_key' => 'fake-key-material',
        ]);

        $project = Project::query()->create([
            'user_id'              => $user->id,
            'server_id'            => $primary->id,
            'name'                 => 'api',
            'deployment_type'      => Project::TYPE_GIT,
            'repo_url'             => 'https://example.com/x.git',
            'branch'               => 'main',
            'deploy_path'          => '/var/www/api',
            'build_commands'       => [],
            'nginx_domain'         => 'api.example.com',
            'ssl_enabled'          => true,
            'load_balance_enabled' => true,
        ]);
        $project->servers()->attach($backend->id, ['is_primary' => false]);
        $project->refresh();

        $config = (new LoadBalancerNginxBuilder)->buildForEntryServer($project, $primary);

        $this->assertStringContainsString('location ^~ /.well-known/acme-challenge/', $config);
        $this->assertStringContainsString('root /var/www/stackpilot-acme;', $config);
        $this->assertStringContainsString('proxy_pass http://', $config);
        $this->assertStringNotContainsString('listen 443 ssl', $config);
        $this->assertStringNotContainsString('return 301 https://', $config);
    }

    public function test_ssl_with_cert_metadata_emits_https_and_redirect(): void
    {
        $user = User::factory()->create();
        $primary = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'edge',
            'host'            => '10.0.0.1',
            'port'            => 22,
            'ssh_user'        => 'deploy',
            'ssh_private_key' => 'fake-key-material',
        ]);
        $backend = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'app1',
            'host'            => '10.0.0.2',
            'port'            => 22,
            'ssh_user'        => 'deploy',
            'ssh_private_key' => 'fake-key-material',
        ]);

        $project = Project::query()->create([
            'user_id'              => $user->id,
            'server_id'            => $primary->id,
            'name'                 => 'api',
            'deployment_type'      => Project::TYPE_GIT,
            'repo_url'             => 'https://example.com/x.git',
            'branch'               => 'main',
            'deploy_path'          => '/var/www/api',
            'build_commands'       => [],
            'nginx_domain'         => 'api.example.com',
            'ssl_enabled'          => true,
            'load_balance_enabled' => true,
            'ssl_expires_at'       => now()->addDays(60),
        ]);
        $project->servers()->attach($backend->id, ['is_primary' => false]);
        $project->refresh();

        $config = (new LoadBalancerNginxBuilder)->buildForEntryServer($project, $primary);

        $this->assertStringContainsString('listen 443 ssl http2;', $config);
        $this->assertStringContainsString('/etc/letsencrypt/live/api.example.com/fullchain.pem', $config);
        $this->assertStringContainsString('/etc/letsencrypt/live/api.example.com/privkey.pem', $config);
        $this->assertStringContainsString('return 301 https://$host$request_uri;', $config);
        $this->assertStringContainsString('location ^~ /.well-known/acme-challenge/', $config);
    }

    public function test_ip_hash_when_sticky_enabled(): void
    {
        $user = User::factory()->create();
        $primary = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'a',
            'host'            => '1.1.1.1',
            'port'            => 22,
            'ssh_user'        => 'u',
            'ssh_private_key' => 'k',
        ]);
        $b1 = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'b',
            'host'            => '2.2.2.2',
            'port'            => 22,
            'ssh_user'        => 'u',
            'ssh_private_key' => 'k',
        ]);

        $project = Project::query()->create([
            'user_id'              => $user->id,
            'server_id'            => $primary->id,
            'name'                 => 'p',
            'deployment_type'      => Project::TYPE_GIT,
            'repo_url'             => 'https://example.com/x.git',
            'branch'               => 'main',
            'deploy_path'          => '/var/www/x',
            'build_commands'       => [],
            'nginx_domain'         => 'x.test',
            'load_balance_enabled' => true,
            'load_balance_sticky'  => true,
        ]);
        $project->servers()->attach($b1->id, ['is_primary' => false]);
        $project->refresh();

        $config = (new LoadBalancerNginxBuilder)->buildForEntryServer($project, $primary);

        $this->assertStringContainsString('ip_hash;', $config);
    }

    public function test_ipv6_backend_host_is_bracketed(): void
    {
        $user = User::factory()->create();
        $primary = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'a',
            'host'            => '1.1.1.1',
            'port'            => 22,
            'ssh_user'        => 'u',
            'ssh_private_key' => 'k',
        ]);
        $b1 = Server::query()->create([
            'user_id'         => $user->id,
            'name'            => 'v6',
            'host'            => '2001:db8::1',
            'port'            => 22,
            'ssh_user'        => 'u',
            'ssh_private_key' => 'k',
        ]);

        $project = Project::query()->create([
            'user_id'              => $user->id,
            'server_id'            => $primary->id,
            'name'                 => 'p',
            'deployment_type'      => Project::TYPE_GIT,
            'repo_url'             => 'https://example.com/x.git',
            'branch'               => 'main',
            'deploy_path'          => '/var/www/x',
            'build_commands'       => [],
            'nginx_domain'         => 'x.test',
            'load_balance_enabled' => true,
        ]);
        $project->servers()->attach($b1->id, ['is_primary' => false]);
        $project->refresh();

        $config = (new LoadBalancerNginxBuilder)->buildForEntryServer($project, $primary);

        $this->assertStringContainsString('server [2001:db8::1]:80 max_fails=3 fail_timeout=30s;', $config);
    }
}
