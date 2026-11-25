<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerCertificate;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\ServerService;
use App\Services\Ssl\ServerTlsScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ServerCertificatesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Server $server;

    private function scan(bool $withCertbot = true, bool $oldStillThere = true): string
    {
        $t = "\t";
        $lines = [
            '__SSHSHIP_TLS_SCAN__',
            "SITE{$t}/etc/nginx/sites-enabled/shop{$t}shop.example.com{$t}1{$t}/etc/letsencrypt/live/shop.example.com/fullchain.pem",
            "CRT{$t}/etc/nginx/sites-enabled/shop{$t}/etc/letsencrypt/live/shop.example.com/fullchain.pem",
        ];
        if ($withCertbot) {
            $lines[] = 'CBLIST';
            $lines[] = "CB{$t}shop.example.com{$t}shop.example.com{$t}2027-02-01 10:00:00+00:00 (VALID: 69 days)";
            if ($oldStillThere) {
                $lines[] = "CB{$t}old.example.com{$t}old.example.com www.old.example.com{$t}2026-10-01 10:00:00+00:00 (INVALID: EXPIRED)";
            }
        }

        return implode("\n", $lines)."\n";
    }

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::query()->create(['owner_id' => $this->owner->id, 'name' => 'T', 'slug' => 't-'.Str::random(5), 'plan' => 'free']);
        TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $this->owner->id, 'role' => TeamMember::ROLE_OWNER, 'accepted_at' => now()]);
        $this->server = Server::query()->create([
            'user_id' => $this->owner->id, 'team_id' => $team->id, 'name' => 'prod', 'host' => '203.0.113.10',
            'port' => 22, 'ssh_user' => 'root', 'ssh_private_key' => 'k',
        ]);
    }

    /** @param  list<string>  $outputs */
    private function fakeExec(array $outputs, array &$scripts = []): void
    {
        $mock = Mockery::mock(ServerService::class);
        $mock->shouldReceive('execScript')->andReturnUsing(function ($s, $script) use (&$outputs, &$scripts) {
            $scripts[] = $script;
            $o = array_shift($outputs) ?? '';

            return ['ok' => ! str_contains($o, 'SSHSHIP_ERROR'), 'output' => $o];
        });
        $this->app->instance(ServerService::class, $mock);
    }

    public function test_scan_lists_certificates_and_marks_unused(): void
    {
        $this->fakeExec([$this->scan()]);
        app(ServerTlsScanner::class)->scan($this->server);

        $certs = ServerCertificate::query()->get()->keyBy('name');
        $this->assertTrue($certs['shop.example.com']->in_use);
        $this->assertSame(['/etc/nginx/sites-enabled/shop'], $certs['shop.example.com']->used_by);
        $this->assertFalse($certs['old.example.com']->in_use);
        $this->assertTrue($certs['old.example.com']->expired());
        $this->assertSame(['old.example.com', 'www.old.example.com'], $certs['old.example.com']->domains);
        $this->assertTrue($this->server->fresh()->certificates_listed);
    }

    public function test_without_root_the_previous_list_is_kept(): void
    {
        $this->fakeExec([$this->scan(), $this->scan(false)]);
        app(ServerTlsScanner::class)->scan($this->server);
        app(ServerTlsScanner::class)->scan($this->server);

        $this->assertSame(2, ServerCertificate::query()->count());
        $this->assertFalse($this->server->fresh()->certificates_listed);
    }

    public function test_delete_unused_certificate(): void
    {
        $scripts = [];
        $this->fakeExec([$this->scan(), "==> Deleting certificate old.example.com\nDeleted all files relating to certificate old.example.com.\nSSHSHIP_DELETED=1\n", $this->scan(true, false)], $scripts);
        app(ServerTlsScanner::class)->scan($this->server);
        $old = ServerCertificate::query()->where('name', 'old.example.com')->first();

        $this->actingAs($this->owner)->deleteJson(route('server-certificates.destroy', $old))
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertStringContainsString("NAME='old.example.com'", $scripts[1]);
        $this->assertStringContainsString('certbot delete --cert-name "$NAME" --non-interactive', $scripts[1]);
        $this->assertStringContainsString('grep -qF -- "/etc/letsencrypt/live/$NAME/"', $scripts[1]); // live re-check
        $this->assertNull(ServerCertificate::query()->where('name', 'old.example.com')->first());
        $this->assertTrue(AuditLog::query()->where('event', 'ssl.certificate_deleted')->exists());
    }

    public function test_in_use_certificate_cannot_be_deleted(): void
    {
        $scripts = [];
        $this->fakeExec([$this->scan()], $scripts);
        app(ServerTlsScanner::class)->scan($this->server);
        $shop = ServerCertificate::query()->where('name', 'shop.example.com')->first();

        $this->actingAs($this->owner)->deleteJson(route('server-certificates.destroy', $shop))
            ->assertStatus(409)->assertJsonFragment(['ok' => false]);
        $this->assertCount(1, $scripts); // never reached the server
        $this->assertNotNull($shop->fresh());
    }

    public function test_server_side_in_use_check_is_reported(): void
    {
        $this->fakeExec([$this->scan(), "SSHSHIP_ERROR=cert_in_use\n"]);
        app(ServerTlsScanner::class)->scan($this->server);
        $old = ServerCertificate::query()->where('name', 'old.example.com')->first();

        $this->actingAs($this->owner)->deleteJson(route('server-certificates.destroy', $old))
            ->assertStatus(422)->assertJson(['code' => 'cert_in_use']);
        $this->assertNotNull($old->fresh());
    }

    public function test_viewer_cannot_delete_and_page_shows_delete_only_for_unused(): void
    {
        $this->fakeExec([$this->scan()]);
        app(ServerTlsScanner::class)->scan($this->server);
        $old = ServerCertificate::query()->where('name', 'old.example.com')->first();

        $viewer = User::factory()->create(['email_verified_at' => now()]);
        TeamMember::query()->create(['team_id' => $this->server->team_id, 'user_id' => $viewer->id, 'role' => TeamMember::ROLE_VIEWER, 'accepted_at' => now()]);
        $viewer->forceFill(['current_team_id' => $this->server->team_id])->save();
        $this->actingAs($viewer)->deleteJson(route('server-certificates.destroy', $old))->assertForbidden();

        $html = $this->actingAs($this->owner)->get(route('domains.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-name="old.example.com"', $html);
        $this->assertStringNotContainsString('data-name="shop.example.com"', $html);
        $this->assertStringContainsString('Unused', $html);
    }
}
