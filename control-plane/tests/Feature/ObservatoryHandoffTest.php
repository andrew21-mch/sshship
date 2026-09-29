<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObservatoryHandoffTest extends TestCase
{
    use RefreshDatabase;

    public function test_handoff_redirect_requires_auth(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);

        $this->get('/observatory/handoff')->assertRedirect();
    }

    public function test_handoff_redirect_issues_code_and_api_redeems_once(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);

        $user = User::factory()->create(['plan' => 'starter', 'email_verified_at' => now()]);

        $response = $this->actingAs($user)->get('/observatory/handoff?next=/servers/1');
        $response->assertRedirect();

        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringStartsWith('https://observatory.example.test/auth/handoff?', $location);

        parse_str(parse_url($location, PHP_URL_QUERY) ?: '', $query);
        $this->assertNotEmpty($query['code'] ?? null);
        $this->assertSame('/servers/1', $query['next'] ?? null);

        $code = $query['code'];

        $redeem = $this->postJson('/api/v1/auth/handoff', ['code' => $code]);
        $redeem->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user'])
            ->assertJsonPath('user.email', $user->email);

        // One-time: second redeem fails
        $this->postJson('/api/v1/auth/handoff', ['code' => $code])
            ->assertStatus(422);
    }

    public function test_handoff_rejects_expired_or_missing_code(): void
    {
        $this->postJson('/api/v1/auth/handoff', ['code' => 'nope'])
            ->assertStatus(422);
    }

    public function test_handoff_blocks_open_redirect_next(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);
        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->get('/observatory/handoff?next=https://evil.example');
        $location = $response->headers->get('Location');
        parse_str(parse_url((string) $location, PHP_URL_QUERY) ?: '', $query);
        $this->assertArrayNotHasKey('next', $query);
    }
}
