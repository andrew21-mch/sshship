<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServerPublicIdRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_model_generates_public_id_and_web_routes_use_it(): void
    {
        $user = User::factory()->create();
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Edge',
            'host' => '192.0.2.10',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        $this->assertNotNull($server->public_id);
        $this->assertSame('public_id', $server->getRouteKeyName());

        $url = route('servers.terminal', $server);
        $this->assertStringContainsString('/servers/'.$server->public_id.'/terminal', $url);
        $this->assertStringNotContainsString('/servers/'.$server->id.'/terminal', $url);
    }

    public function test_missing_public_id_is_restored_before_route_generation(): void
    {
        $user = User::factory()->create();
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Legacy',
            'host' => '192.0.2.15',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        DB::table('servers')->where('id', $server->id)->update(['public_id' => null]);

        $loaded = Server::query()->findOrFail($server->id);

        $this->assertNotSame('', trim((string) $loaded->public_id));
        $url = route('servers.terminal', $loaded);
        $this->assertStringContainsString('/servers/'.$loaded->public_id.'/terminal', $url);
    }

    public function test_partial_select_does_not_rotate_public_id(): void
    {
        $user = User::factory()->create();
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Stable',
            'host' => '192.0.2.25',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);
        $original = $server->public_id;

        Server::query()->select(['id'])->get();
        Server::query()->select('id', 'name')->first();

        $this->assertSame($original, DB::table('servers')->where('id', $server->id)->value('public_id'));

        $this->actingAs($user)
            ->get('/servers/'.$original)
            ->assertOk();
    }

    public function test_legacy_numeric_web_server_links_still_resolve(): void
    {
        $user = User::factory()->create();
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Legacy',
            'host' => '192.0.2.20',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        $this->actingAs($user)
            ->get('/servers/'.$server->id)
            ->assertOk()
            ->assertSee('Legacy');
    }

    public function test_api_server_show_accepts_public_id_and_legacy_numeric(): void
    {
        $user = User::factory()->create();
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'API Server',
            'host' => '192.0.2.30',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/servers/'.$server->public_id)
            ->assertOk()
            ->assertJsonPath('id', $server->id)
            ->assertJsonPath('public_id', $server->public_id);

        $this->getJson('/api/v1/servers/'.$server->id)
            ->assertOk()
            ->assertJsonPath('public_id', $server->public_id);
    }
}
