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
        $this->fakeDns([
            '203.0.113.10' => ['203.0.113.10'],
            'api.example.com' => ['203.0.113.10'],
            'new.example.com' => ['203.0.113.10'],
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
        // initial scan, then prepare → request → renewal → re-scan (now serving the api cert).
        $this->fakeServer($this->scanOutput(), "SSHSHIP_STEP_OK\n", "Congratulations!\nSSHSHIP_OK=1 name=api.example.com\n", "SSHSHIP_RENEWAL=systemd\nSSHSHIP_STEP_OK\n", $this->scanOutput(true));
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();
        $api->forceFill(['ssl_status' => 'issuing'])->save();
        Http::fake(['https://api.example.com/*' => Http::response('ok', 200)]);

        app()->call([new IssueServerDomainCertJob($api->id, $this->owner->id), 'handle']);

        $api->refresh();
        $this->assertSame('active', $api->state());
        $this->assertTrue($api->verified_public);
        $this->assertNull($api->ssl_error);
        // Every step recorded, in order, all done; marker lines hidden from the output people read.
        $this->assertSame(['dns', 'prepare', 'request', 'renewal', 'scan', 'verify'], array_column($api->ssl_steps, 'key'));
        $this->assertSame(['done'], array_values(array_unique(array_column($api->ssl_steps, 'status'))));
        $this->assertStringContainsString('Congratulations!', $api->ssl_steps[2]['output']);
        $this->assertStringNotContainsString('SSHSHIP_', implode("\n", array_column($api->ssl_steps, 'output')));
    }

    public function test_job_reports_when_port_443_is_closed_to_the_internet(): void
    {
        $this->fakeServer($this->scanOutput(), "SSHSHIP_STEP_OK\n", "SSHSHIP_OK=1 name=api.example.com\n", "SSHSHIP_STEP_OK\n", $this->scanOutput(true));
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));

        app()->call([new IssueServerDomainCertJob($api->id, $this->owner->id), 'handle']);

        $api->refresh();
        $this->assertFalse($api->verified_public);
        $this->assertStringContainsString('port 443', (string) $api->ssl_error);
        $verify = collect($api->ssl_steps)->firstWhere('key', 'verify');
        $this->assertSame('failed', $verify['status']);
        $this->assertStringContainsString('port 443', $verify['error']);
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
            ->assertSee('data-action="enable"', false)
            ->assertSee('Wrong certificate')
            ->assertSee('/etc/nginx/sites-enabled/shop');
    }

    public function test_page_queues_background_scan_for_unscanned_server(): void
    {
        Queue::fake();
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk();
        Queue::assertPushed(\App\Jobs\ScanServerDomainsJob::class);
    }

    private function fakeDns(array $map): void
    {
        $this->app->instance(\App\Services\Ssl\DnsResolver::class, new class($map) extends \App\Services\Ssl\DnsResolver {
            public function __construct(private array $map) {}

            public function ips(string $host): array
            {
                return $this->map[$host] ?? [];
            }
        });
    }

    public function test_add_domain_checks_dns_first_and_allows_issue_anyway(): void
    {
        Queue::fake();
        $this->fakeDns(['203.0.113.10' => ['203.0.113.10'], 'new.example.com' => ['104.21.3.4']]);
        $url = route('servers.domains.add', $this->server);

        $this->actingAs($this->owner)->postJson($url, ['hostname' => 'new.example.com', 'type' => 'proxy', 'port' => 3000])
            ->assertStatus(422)->assertJson(['dns_mismatch' => true]);
        Queue::assertNothingPushed();

        $this->actingAs($this->owner)->postJson($url, ['hostname' => 'https://New.Example.com/', 'type' => 'proxy', 'port' => 3000, 'www' => 1, 'force' => 1])
            ->assertStatus(202)->assertJson(['hostname' => 'new.example.com', 'state' => 'issuing']);
        Queue::assertPushed(IssueServerDomainCertJob::class, fn ($j) => $j->site === ['type' => 'proxy', 'port' => 3000, 'root' => '', 'www' => true]);
    }

    public function test_add_domain_validates_input(): void
    {
        Queue::fake();
        $url = route('servers.domains.add', $this->server);
        $this->actingAs($this->owner)->postJson($url, ['hostname' => 'x.com;reboot', 'type' => 'proxy', 'port' => 80, 'force' => 1])->assertStatus(422);
        $this->actingAs($this->owner)->postJson($url, ['hostname' => 'x.example.com', 'type' => 'static', 'root' => '/var/www/../etc', 'force' => 1])->assertStatus(422);
        $this->actingAs($this->owner)->postJson($url, ['hostname' => 'x.example.com', 'type' => 'static', 'root' => '/var/www/x;rm', 'force' => 1])->assertStatus(422);
        $this->actingAs($this->owner)->postJson($url, ['hostname' => '203.0.113.5', 'type' => 'proxy', 'port' => 80, 'force' => 1])->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_one_click_job_creates_site_issues_and_verifies(): void
    {
        $newScan = $this->scanOutput()."SITE\t/etc/nginx/sites-available/sshship-new.example.com.conf\tnew.example.com\t1\t/etc/letsencrypt/live/new.example.com/fullchain.pem\n"
            ."CERT\tnew.example.com\t".now()->addDays(89)->format('M j H:i:s Y')." GMT\tC = US, O = Let's Encrypt, CN = R11\tnew.example.com\n";
        $calls = [];
        $mock = Mockery::mock(ServerService::class);
        $mock->shouldReceive('execScript')->andReturnUsing(function ($server, $script) use (&$calls, $newScan) {
            $calls[] = $script;

            return match (count($calls)) {
                1 => ['ok' => true, 'output' => "==> Creating NGINX site\nSSHSHIP_SITE=created file=/etc/nginx/sites-available/sshship-new.example.com.conf\n"],
                2 => ['ok' => true, 'output' => "SSHSHIP_STEP_OK\n"],
                3 => ['ok' => true, 'output' => "SSHSHIP_OK=1 name=new.example.com\n"],
                4 => ['ok' => true, 'output' => "SSHSHIP_STEP_OK\n"],
                default => ['ok' => true, 'output' => $newScan],
            };
        });
        $this->app->instance(ServerService::class, $mock);
        Http::fake(['https://new.example.com/*' => Http::response('', 302)]);

        $domain = ServerDomain::query()->create(['server_id' => $this->server->id, 'hostname' => 'new.example.com', 'ssl_status' => 'issuing']);
        app()->call([new IssueServerDomainCertJob($domain->id, $this->owner->id, false, ['type' => 'proxy', 'port' => 8080, 'root' => '', 'www' => false]), 'handle']);

        $this->assertStringContainsString("base64 -d", $calls[0]);
        $this->assertStringContainsString(base64_encode(app(\App\Services\Ssl\NginxSiteBuilder::class)->config(['new.example.com'], ['type' => 'proxy', 'port' => 8080])), $calls[0]);
        $this->assertStringContainsString("-d 'new.example.com'", $calls[2]);

        $domain->refresh();
        $this->assertSame('active', $domain->state());
        $this->assertTrue($domain->verified_public);
        $this->assertStringContainsString('/etc/nginx/sites-available/sshship-new.example.com.conf', (string) $domain->nginx_file);
        $this->assertSame(['dns', 'site', 'prepare', 'request', 'renewal', 'scan', 'verify'], array_column($domain->ssl_steps, 'key'));
    }

    public function test_nginx_site_config_shapes(): void
    {
        $b = app(\App\Services\Ssl\NginxSiteBuilder::class);
        $proxy = $b->config(['a.example.com', 'www.a.example.com'], ['type' => 'proxy', 'port' => 3000]);
        $this->assertStringContainsString('server_name a.example.com www.a.example.com;', $proxy);
        $this->assertStringContainsString('proxy_pass http://127.0.0.1:3000;', $proxy);
        $this->assertStringContainsString('proxy_set_header Host $host;', $proxy);
        $static = $b->config(['a.example.com'], ['type' => 'static', 'root' => '/var/www/site']);
        $this->assertStringContainsString('root /var/www/site;', $static);
        $this->assertStringContainsString('try_files $uri $uri/ =404;', $static);
    }

    public function test_domains_page_has_one_click_controls(): void
    {
        Queue::fake();
        $this->actingAs($this->owner)->get(route('domains.index'))
            ->assertOk()
            ->assertSee('data-toggle-add>', false)
            ->assertSee('+ Add domain &amp; SSL', false)
            ->assertSee('Add domain &amp; issue SSL', false)
            ->assertSee('id="ssl-modal"', false)
            ->assertSee('data-auto-scan', false)
            // the project domain not in NGINX yet gets a one-click button
            ->assertSee('data-prefill-add', false);
    }

    public function test_viewer_sees_status_but_no_action_buttons(): void
    {
        Queue::fake();
        $this->fakeServer($this->scanOutput());
        app(ServerTlsScanner::class)->scan($this->server);
        $viewer = User::factory()->create(['email_verified_at' => now()]);
        TeamMember::query()->create(['team_id' => $this->server->team_id, 'user_id' => $viewer->id, 'role' => TeamMember::ROLE_VIEWER, 'accepted_at' => now()]);
        $viewer->forceFill(['current_team_id' => $this->server->team_id])->save();

        $this->actingAs($viewer)->get(route('domains.index'))
            ->assertOk()
            ->assertSee('api.example.com')
            ->assertDontSee('data-action="enable"', false)
            ->assertDontSee('data-toggle-add>', false);
    }

    public function test_failure_stops_at_the_failing_step_and_skips_the_rest(): void
    {
        $this->fakeServer(
            $this->scanOutput(),
            "SSHSHIP_STEP_OK\n",
            "Certbot failed to authenticate some domains\nDetail: Timeout during connect (likely firewall problem)\nSSHSHIP_ERROR=certbot_failed\n",
        );
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();

        app()->call([new IssueServerDomainCertJob($api->id, $this->owner->id), 'handle']);

        $api->refresh();
        $byKey = collect($api->ssl_steps)->keyBy('key');
        $this->assertSame('done', $byKey['prepare']['status']);
        $this->assertSame('failed', $byKey['request']['status']);
        $this->assertStringContainsString('port 80', $byKey['request']['error']);
        $this->assertStringContainsString('Timeout during connect', $byKey['request']['output']);
        $this->assertSame(['skipped'], array_values(array_unique([$byKey['renewal']['status'], $byKey['scan']['status'], $byKey['verify']['status']])));
        $this->assertSame('failed', $api->state());
    }

    public function test_dns_mismatch_is_a_warning_not_a_stop(): void
    {
        $this->fakeDns(['203.0.113.10' => ['203.0.113.10'], 'api.example.com' => ['104.21.9.9']]);
        $this->fakeServer($this->scanOutput(), "SSHSHIP_STEP_OK\n", "SSHSHIP_OK=1 name=api.example.com\n", "SSHSHIP_STEP_OK\n", $this->scanOutput(true));
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();
        Http::fake(['https://api.example.com/*' => Http::response('ok')]);

        app()->call([new IssueServerDomainCertJob($api->id, $this->owner->id), 'handle']);

        $dns = collect($api->fresh()->ssl_steps)->firstWhere('key', 'dns');
        $this->assertSame('warning', $dns['status']);
        $this->assertStringContainsString('104.21.9.9', $dns['output']);
        $this->assertSame('active', $api->fresh()->state());
    }

    public function test_clicking_issue_ssl_seeds_steps_for_the_modal_and_status_returns_them(): void
    {
        Queue::fake();
        $this->fakeServer($this->scanOutput());
        app(ServerTlsScanner::class)->scan($this->server);
        $api = ServerDomain::query()->where('hostname', 'api.example.com')->first();

        $this->actingAs($this->owner)->postJson(route('server-domains.enable', $api))
            ->assertStatus(202)
            ->assertJsonPath('state', 'issuing')
            ->assertJsonPath('steps.0.key', 'dns')
            ->assertJsonPath('steps.0.status', 'pending')
            ->assertJsonCount(6, 'steps');

        $this->actingAs($this->owner)->getJson(route('server-domains.status', $api))
            ->assertOk()->assertJsonCount(6, 'steps')->assertJsonPath('url', 'https://api.example.com');
    }
}
