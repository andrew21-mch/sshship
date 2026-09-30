<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerGroupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_can_create_group_and_assign_on_server_update(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = $this->makeServer($user, 'Web');

        $this->actingAs($user)
            ->post(route('server-groups.store'), ['name' => 'Production'])
            ->assertRedirect();

        $group = ServerGroup::query()->where('name', 'Production')->first();
        $this->assertNotNull($group);

        $this->actingAs($user)
            ->put(route('servers.update', $server), [
                'name' => $server->name,
                'host' => $server->host,
                'port' => $server->port,
                'ssh_user' => $server->ssh_user,
                'server_group_id' => $group->id,
            ])
            ->assertRedirect(route('servers.index'));

        $this->assertSame($group->id, $server->fresh()->server_group_id);
    }

    public function test_can_create_group_inline_via_server_group_name(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = $this->makeServer($user, 'Api');

        $this->actingAs($user)
            ->put(route('servers.update', $server), [
                'name' => $server->name,
                'host' => $server->host,
                'port' => $server->port,
                'ssh_user' => $server->ssh_user,
                'server_group_id' => '',
                'server_group_name' => 'Staging',
            ])
            ->assertRedirect(route('servers.index'));

        $group = ServerGroup::query()->where('name', 'Staging')->first();
        $this->assertNotNull($group);
        $this->assertSame($group->id, $server->fresh()->server_group_id);
    }

    public function test_servers_index_filters_by_group(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $group = ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'EU',
        ]);
        $in = $this->makeServer($user, 'InGroup');
        $in->update(['server_group_id' => $group->id]);
        $this->makeServer($user, 'OutGroup');

        $this->actingAs($user)
            ->get(route('servers.index', ['group' => $group->id]))
            ->assertOk()
            ->assertSee('InGroup')
            ->assertDontSee('OutGroup');
    }

    public function test_monitoring_filters_by_group(): void
    {
        // Group filtering for metrics now lives in Observatory; Blade monitoring redirects.
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);

        $user = User::factory()->create(['plan' => 'starter']);
        $group = ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Prod',
        ]);
        $in = $this->makeServer($user, 'MonIn');
        $in->update(['server_group_id' => $group->id]);
        $this->makeServer($user, 'MonOut');

        $this->actingAs($user)
            ->get(route('monitoring.index', ['group' => $group->id]))
            ->assertRedirect();
    }

    public function test_deleting_group_ungroups_servers(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $group = ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Temp',
        ]);
        $server = $this->makeServer($user, 'Orphan');
        $server->update(['server_group_id' => $group->id]);

        $this->actingAs($user)
            ->delete(route('server-groups.destroy', $group))
            ->assertRedirect();

        $this->assertDatabaseMissing('server_groups', ['id' => $group->id]);
        $this->assertNull($server->fresh()->server_group_id);
    }

    public function test_can_quick_assign_server_group_from_index(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $group = ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Production',
        ]);
        $server = $this->makeServer($user, 'Quick');

        $this->actingAs($user)
            ->get(route('servers.index'))
            ->assertOk()
            ->assertSee('name="server_group_id"', false);

        $this->actingAs($user)
            ->put(route('servers.group', $server), [
                'server_group_id' => $group->id,
            ])
            ->assertRedirect();

        $this->assertSame($group->id, $server->fresh()->server_group_id);

        $this->actingAs($user)
            ->put(route('servers.group', $server), [
                'server_group_id' => '',
            ])
            ->assertRedirect();

        $this->assertNull($server->fresh()->server_group_id);
    }

    private function makeServer(User $user, string $name): Server
    {
        return Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => $name,
            'host' => strtolower($name).'.example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => "-----BEGIN OPENSSH PRIVATE KEY-----\nfake\n-----END OPENSSH PRIVATE KEY-----",
        ]);
    }
}
