<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_me_returns_user_plan_and_auth_metadata(): void
    {
        $user = User::factory()->create(['plan' => 'starter', 'name' => 'Ada']);
        Sanctum::actingAs($user, ['read'], 'sanctum');

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('plan', 'Starter')
            ->assertJsonPath('features.metrics', true)
            ->assertJsonPath('auth.can_read_metrics', true)
            ->assertJsonStructure(['links' => ['dashboard', 'api_tokens']]);
    }

    public function test_me_with_bearer_token_includes_token_metadata(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $plain = $user->createToken('observatory', ['read'])->plainTextToken;

        $this->withToken($plain)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('auth.token_name', 'observatory')
            ->assertJsonPath('auth.abilities', ['read'])
            ->assertJsonPath('auth.can_read_metrics', true);
    }

    public function test_me_does_not_500_when_token_abilities_are_null(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $new = $user->createToken('legacy', ['read']);
        $new->accessToken->forceFill(['abilities' => null])->save();

        $this->withToken($new->plainTextToken)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('auth.abilities', [])
            ->assertJsonPath('auth.can_read_metrics', false);
    }

    public function test_login_issues_bearer_token(): void
    {
        $user = User::factory()->create([
            'email' => 'obs@example.com',
            'password' => 'password',
            'plan' => 'starter',
        ]);

        $this->postJson('/api/v1/login', [
            'email' => 'obs@example.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'email']])
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_monitoring_overview_forbids_token_with_null_abilities(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $new = $user->createToken('legacy', ['read']);
        $new->accessToken->forceFill(['abilities' => null])->save();

        $this->withToken($new->plainTextToken)
            ->getJson('/api/v1/monitoring/overview')
            ->assertForbidden();
    }
}
