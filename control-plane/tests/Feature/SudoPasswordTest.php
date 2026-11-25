<?php

namespace Tests\Feature;

use App\Jobs\IssueServerDomainCertJob;
use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerDomain;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\ServerService;
use App\Services\Ssl\DnsResolver;
use App\Services\Ssl\ServerTlsScanner;
use App\Services\Ssl\SudoShell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SudoPasswordTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::query()->create(['owner_id' => $this->owner->id, 'name' => 'T', 'slug' => 't-'.Str::random(5), 'plan' => 'free']);
        TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $this->owner->id, 'role' => TeamMember::ROLE_OWNER, 'accepted_at' => now()]);
        $this->server = Server::query()->create([
            'user_id' => $this->owner->id, 'team_id' => $team->id, 'name' => 'prod', 'host' => '203.0.113.10',
            'port' => 22, 'ssh_user' => 'deploy', 'ssh_private_key' => 'k',
        ]);
    }

    private function fakeExec(string ...$outputs): void
    {
        $mock = Mockery::mock(ServerService::class);
        $mock->shouldReceive('execScript')->andReturnValues(array_map(fn ($o) => ['ok' => ! str_contains($o, 'SSHSHIP_ERROR'), 'output' => $o], $outputs));
        $this->app->instance(ServerService::class, $mock);
    }

    public function test_header_disables_errexit_and_never_contains_the_raw_password(): void
    {
        $h = SudoShell::header("s3cr3t'pw");
        $this->assertStringStartsWith("set +e\n", $h);
        $this->assertStringNotContainsString("s3cr3t'pw", $h);
        $this->assertStringContainsString(base64_encode("s3cr3t'pw"), $h);
        $this->assertStringContainsString("sudo -S -p '' -v", $h);
        $this->assertStringContainsString('exit 1', SudoShell::header(null, true));
        $this->assertStringNotContainsString('exit 1', SudoShell::header(null, false));
    }

    public function test_scan_script_survives_bash_errexit_like_the_executor(): void
    {
        // The executor runs `bash -se`. A site without ssl_certificate must not abort the scan.
        $dir = sys_get_temp_dir().'/sshship-nginx-'.Str::random(6);
        mkdir("$dir/sites-enabled", 0777, true);
        file_put_contents("$dir/sites-enabled/a", "server {\n    listen 80;\n    server_name a.example.com;\n}\n");
        file_put_contents("$dir/sites-enabled/b", "server {\n    listen 80;\n    server_name b.example.com;\n}\n");
        $script = str_replace('/etc/nginx/', $dir.'/', ServerTlsScanner::script(null));

        $p = new Process(['bash', '-se']);
        $p->setInput($script);
        $p->setTimeout(60);
        $p->run();

        $this->assertStringContainsString("SITE\t$dir/sites-enabled/a\ta.example.com", $p->getOutput());
        $this->assertStringContainsString("SITE\t$dir/sites-enabled/b\tb.example.com", $p->getOutput());
        $this->assertSame(0, $p->getExitCode());
    }

    public function test_unreadable_nginx_files_are_reported_with_the_reason(): void
    {
        // Scans keep going without root (exit 0); the sudo code is only a warning.
        $mock = Mockery::mock(ServerService::class);
        $mock->shouldReceive('execScript')->andReturn(['ok' => true, 'output' => "SSHSHIP_ERROR=sudo_password_needed\n__SSHSHIP_TLS_SCAN__\nUNREADABLE\t/etc/nginx/sites-enabled/shop\nSITE\t/etc/nginx/sites-enabled/api\tapi.example.com\t0\t\n"]);
        $this->app->instance(ServerService::class, $mock);

        $res = app(ServerTlsScanner::class)->scan($this->server);

        $this->assertTrue($res['ok']);
        $err = (string) $this->server->fresh()->domains_scan_error;
        $this->assertStringContainsString('/etc/nginx/sites-enabled/shop', $err);
        $this->assertStringContainsString('deploy', $err);
        $this->assertStringContainsString('sudo asks for a password', $err);
    }

    public function test_sudo_password_is_tested_before_saving_and_stored_encrypted(): void
    {
        $url = route('servers.sudo-password', $this->server);

        $this->fakeExec("SSHSHIP_ERROR=sudo_password_wrong\n");
        $this->actingAs($this->owner)->putJson($url, ['password' => 'wrong'])
            ->assertStatus(422)->assertJsonFragment(['ok' => false]);
        $this->assertNull($this->server->fresh()->sudo_password);

        $this->fakeExec("==> Using sudo as deploy\nSSHSHIP_SUDO_OK user=deploy\n");
        $this->actingAs($this->owner)->putJson($url, ['password' => 'right-one'])
            ->assertOk()->assertJson(['ok' => true, 'saved' => true]);

        $this->assertSame('right-one', $this->server->fresh()->sudo_password);
        $raw = DB::table('servers')->where('id', $this->server->id)->value('sudo_password');
        $this->assertNotSame('right-one', $raw); // encrypted at rest
        $this->assertStringNotContainsString('right-one', json_encode(AuditLog::query()->get()->toArray()));
        $this->assertArrayNotHasKey('sudo_password', $this->server->fresh()->toArray()); // hidden

        $this->actingAs($this->owner)->putJson($url, ['password' => ''])->assertOk()->assertJson(['saved' => false]);
        $this->assertNull($this->server->fresh()->sudo_password);
    }

    public function test_viewer_cannot_set_sudo_password(): void
    {
        $viewer = User::factory()->create(['email_verified_at' => now()]);
        TeamMember::query()->create(['team_id' => $this->server->team_id, 'user_id' => $viewer->id, 'role' => TeamMember::ROLE_VIEWER, 'accepted_at' => now()]);
        $viewer->forceFill(['current_team_id' => $this->server->team_id])->save();

        $this->actingAs($viewer)->putJson(route('servers.sudo-password', $this->server), ['password' => 'x'])->assertForbidden();
    }

    public function test_issue_ssl_stops_with_a_sudo_code_the_modal_can_act_on(): void
    {
        $this->app->instance(DnsResolver::class, new class extends DnsResolver {
            public function ips(string $host): array
            {
                return ['203.0.113.10'];
            }
        });
        $this->fakeExec("SSHSHIP_ERROR=sudo_password_needed\n");
        $d = ServerDomain::query()->create(['server_id' => $this->server->id, 'hostname' => 'api.example.com', 'ssl_status' => 'issuing']);

        app()->call([new IssueServerDomainCertJob($d->id, $this->owner->id), 'handle']);

        $prepare = collect($d->fresh()->ssl_steps)->firstWhere('key', 'prepare');
        $this->assertSame('failed', $prepare['status']);
        $this->assertSame('sudo_password_needed', $prepare['code']);
        $this->assertStringContainsString('sudo asks for a password', $prepare['error']);

        $this->actingAs($this->owner)->getJson(route('server-domains.status', $d))
            ->assertOk()
            ->assertJson(['ssh_user' => 'deploy', 'sudo_password_set' => false])
            ->assertJsonPath('sudo_url', route('servers.sudo-password', $this->server));
    }

    public function test_saved_password_is_used_by_every_ssl_script(): void
    {
        $this->server->forceFill(['sudo_password' => 'pw-123'])->save();
        $scripts = [];
        $mock = Mockery::mock(ServerService::class);
        $mock->shouldReceive('execScript')->andReturnUsing(function ($s, $script) use (&$scripts) {
            $scripts[] = $script;

            return ['ok' => false, 'output' => "SSHSHIP_ERROR=certbot_failed\n"];
        });
        $this->app->instance(ServerService::class, $mock);
        $this->app->instance(DnsResolver::class, new class extends DnsResolver {
            public function ips(string $host): array
            {
                return [];
            }
        });
        $d = ServerDomain::query()->create(['server_id' => $this->server->id, 'hostname' => 'api.example.com']);

        app()->call([new IssueServerDomainCertJob($d->id, $this->owner->id), 'handle']);

        $this->assertNotEmpty($scripts);
        $this->assertStringContainsString(base64_encode('pw-123'), $scripts[0]);
    }
}
