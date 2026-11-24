<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TerminalTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_cached_token_holds_no_private_key_and_is_one_time(): void
    {
        config(['executor.shared_secret' => 'exec-secret']);
        $user = User::factory()->create(['email_verified_at' => now(), 'plan' => 'pro', 'plan_expires_at' => now()->addMonth()]);
        $server = Server::query()->create([
            'user_id' => $user->id, 'name' => 'web', 'host' => '203.0.113.7', 'port' => 22,
            'ssh_user' => 'deploy', 'ssh_private_key' => 'PRIVATE-KEY-MATERIAL',
        ]);

        $token = 'tok_'.str_repeat('a', 40);
        Cache::put('terminal:'.hash('sha256', $token), ['server_id' => $server->id, 'user_id' => $user->id], 60);
        $this->assertStringNotContainsString('PRIVATE', json_encode(Cache::get('terminal:'.hash('sha256', $token))));

        $this->postJson('/api/internal/terminal/credentials', ['token' => $token], ['Authorization' => 'Bearer exec-secret'])
            ->assertOk()
            ->assertJson(['host' => '203.0.113.7', 'ssh_private_key' => 'PRIVATE-KEY-MATERIAL']);

        $this->postJson('/api/internal/terminal/credentials', ['token' => $token], ['Authorization' => 'Bearer exec-secret'])
            ->assertStatus(401);
    }

    public function test_requires_executor_secret(): void
    {
        config(['executor.shared_secret' => 'exec-secret']);
        $this->postJson('/api/internal/terminal/credentials', ['token' => 'x'], ['Authorization' => 'Bearer nope'])
            ->assertStatus(401);
    }
}
