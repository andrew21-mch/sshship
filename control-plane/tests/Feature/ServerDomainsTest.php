<?php

namespace Tests\Feature;

use App\Jobs\IssueServerDomainCertJob;
use App\Models\Project;
use App\Models\Server;
use App\Models\ServerDomain;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\ServerService;
use App\Services\Ssl\ServerTlsScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ServerDomainsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Server $server;

    private Project $project;

    /** What the scan script prints on a typical box. */
    private function scanOutput(bool $apiHasCert = false): string
    {
        $t = "\t";
        $future = now()->addDays(70)->format('M j H:i:s Y').' GMT';
        $lines = [
            '__SSHSHIP_TLS_SCAN__',
            // shop.example.com + www twin, certbot-managed (HTTP block + 443 block in one file)
            "SITE{$t}/etc/nginx/sites-enabled/shop{$t}shop.example.com,www.shop.example.com{$t}1{$t}/etc/letsencrypt/live/shop.example.com/fullchain.pem",
            // api.example.com: HTTP only
            "SITE{$t}/etc/nginx/sites-enabled/api{$t}api.example.com{$t}".($apiHasCert ? '1' : '0')."{$t}",
            // old.example.com: served the shop certificate (wrong one)
            "SITE{$t}/etc/nginx/conf.d/old.conf{$t}old.example.com{$t}1{$t}",
            // ignored names
            "SITE{$t}/etc/nginx/sites-enabled/default{$t}_,localhost,*.wild.example.com{$t}0{$t}",
            "CERT{$t}shop.example.com{$t}{$future}{$t}C = US, O = Let's Encrypt, CN = R11{$t}shop.example.com,www.shop.example.com",
            "CERT{$t}www.shop.example.com{$t}{$future}{$t}C = US, O = Let's Encrypt, CN = R11{$t}shop.example.com,www.shop.example.com",
            "CERT{$t}old.example.com{$t}{$future}{$t}C = US, O = Let's Encrypt, CN = R11{$t}shop.example.com,www.shop.example.com",
            "CB{$t}shop.example.com{$t}shop.example.com www.shop.example.com{$t}2027-02-01 10:00:00+00:00 (VALID: 69 days)",
        ];
        if ($apiHasCert) {
            $lines[] = "CERT{$t}api.example.com{$t}{$future}{$t}C = US, O = Let's Encrypt, CN = R10{$t}api.example.com";
        }

        return implode("\n", $lines)."\n";
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::query()->create(['owner_id' => $this->owner->id, 'name' => 'T', 'slug' => 't-'.Str::random(5), 'plan' => 'free']);
        TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $this->owner->id, 'role' => TeamMember::ROLE_OWNER, 'accepted_at' => now()]);
        $this->server = Server::query()->create([
            'user_id' => $this->owner->id, 'team_id' => $team->id, 'name' => 'prod', 'host' => '203.0.113.10',
            'port' => 22, 'ssh_user' => 'root', 'ssh_private_key' => 'k',
        ]);
        // A project that sshship thinks is HTTP-only, although the server already serves HTTPS for it.
        $this->project = Project::query()->create([
            'user_id' => $this->owner->id, 'team_id' => $team->id, 'server_id' => $this->server->id, 'name' => 'shop',
            'deployment_type' => Project::TYPE_GIT, 'repo_url' => 'git@github.com:a/b.git', 'branch' => 'main',
            'deploy_path' => '/var/www/shop', 'build_commands' => [], 'nginx_enabled' => true, 'nginx_domain' => 'shop.example.com',
            'ssl_enabled' => false,
        ]);
    }

    private function fakeServer(string ...$outputs): void
    {
        $mock = Mockery::mock(ServerService::class);
        $mock->shouldReceive('execScript')->andReturnValues(array_map(fn ($o) => ['ok' => true, 'output' => $o], $outputs));
        $this->app->instance(ServerService::class, $mock);
    }

    public function test_scan_reads_real_https_state_and_syncs_projects(): void
    {
        $this->fakeServer($this->scanOutput());

        $res = app(ServerTlsScanner::class)->scan($this->server);
        $this->assertTrue($res['ok']);
        $this->assertSame(4, $res['count']); // shop, www.shop, api, old — not _, localhost, wildcard

        $d = ServerDomain::query()->where('server_id', $this->server->id)->get()->keyBy('hostname');
        $this->assertSame('active', $d['shop.example.com']->state());
        $this->assertTrue($d['shop.example.com']->managed_by_certbot);
        $this->assertSame("Let's Encrypt (R11)", $d['shop.example.com']->certificate_issuer);
        $this->assertSame('http', $d['api.example.com']->state());
        $this->assertSame('mismatch', $d['old.example.com']->state());
        $this->assertSame($this->project->id, $d['shop.example.com']->project_id);

        // The project now reflects reality: HTTPS is on.
        $p = $this->project->fresh();
        $this->assertTrue($p->ssl_enabled);
        $this->assertSame('active', $p->ssl_setup_status);
        $this->assertNotNull($p->ssl_expires_at);
    }

    public function test_hostnames_removed_from_nginx_disappear_on_rescan(): void
    {
        $this->fakeServer($this->scanOutput(), "__SSHSHIP_TLS_SCAN__\nSITE\t/etc/nginx/sites-enabled/api\tapi.example.com\t0\t\n");
        app(ServerTlsScanner::class)->scan($this->server);
        app(ServerTlsScanner::class)->scan($this->server);

        $this->assertSame(['api.example.com'], ServerDomain::query()->pluck('hostname')->all());
    }

    public function test_wildcard_san_matching(): void
    {
        $this->assertTrue(ServerTlsScanner::sanCovers(['*.example.com'], 'api.example.com'));
        $this->assertFalse(ServerTlsScanner::sanCovers(['*.example.com'], 'a.b.example.com'));
        $this->assertFalse(ServerTlsScanner::sanCovers(['*.example.com'], 'example.com'));
    }

    public function test_enable_https_queues_job_for_managers_only(): void
    {
        Queue::fake();
        $this->fakeServer($this->scanOutput());
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();

        $viewer = User::factory()->create(['email_verified_at' => now()]);
        TeamMember::query()->create(['team_id' => $this->server->team_id, 'user_id' => $viewer->id, 'role' => TeamMember::ROLE_VIEWER, 'accepted_at' => now()]);
        $viewer->forceFill(['current_team_id' => $this->server->team_id])->save();
        $this->actingAs($viewer)->postJson(route('server-domains.enable', $api))->assertForbidden();

        $this->actingAs($this->owner)->postJson(route('server-domains.enable', $api))
            ->assertStatus(202)->assertJson(['state' => 'issuing', 'hostname' => 'api.example.com']);
        Queue::assertPushed(IssueServerDomainCertJob::class);
        $this->actingAs($this->owner)->postJson(route('server-domains.enable', $api))->assertStatus(409);
    }

    public function test_job_issues_rescans_and_verifies_from_internet(): void
    {
        // 1st call: initial scan; 2nd: certbot; 3rd: re-scan now showing api cert.
        $this->fakeServer($this->scanOutput(), "Congratulations!\nSSHSHIP_OK=1 name=api.example.com\n", $this->scanOutput(true));
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();
        $api->forceFill(['ssl_status' => 'issuing'])->save();
        Http::fake(['https://api.example.com/*' => Http::response('ok', 200)]);

        app()->call([new IssueServerDomainCertJob($api->id, $this->owner->id), 'handle']);

        $api->refresh();
        $this->assertSame('active', $api->state());
        $this->assertTrue($api->verified_public);
        $this->assertNull($api->ssl_error);
    }

    public function test_job_reports_when_port_443_is_closed_to_the_internet(): void
    {
        $this->fakeServer($this->scanOutput(), "SSHSHIP_OK=1 name=api.example.com\n", $this->scanOutput(true));
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));

        app()->call([new IssueServerDomainCertJob($api->id, $this->owner->id), 'handle']);

        $api->refresh();
        $this->assertFalse($api->verified_public);
        $this->assertStringContainsString('port 443', (string) $api->ssl_error);
    }

    public function test_domains_page_shows_scanned_domains_grouped_by_server(): void
    {
        Queue::fake();
        $this->fakeServer($this->scanOutput());
        app(ServerTlsScanner::class)->scan($this->server);

        $this->actingAs($this->owner)->get(route('domains.index'))
            ->assertOk()
            ->assertSee('prod')
            ->assertSee('api.example.com')
            ->assertSee('Enable HTTPS')
            ->assertSee('Wrong certificate')
            ->assertSee('/etc/nginx/sites-enabled/shop');
    }

    public function test_page_queues_background_scan_for_unscanned_server(): void
    {
        Queue::fake();
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk();
        Queue::assertPushed(\App\Jobs\ScanServerDomainsJob::class);
    }
}
