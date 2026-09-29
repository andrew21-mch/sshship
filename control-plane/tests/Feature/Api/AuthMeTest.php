<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuthLoginNotifier;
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

    public function test_login_invalid_credentials_returns_422_not_generic_500(): void
    {
        User::factory()->create([
            'email' => 'obs@example.com',
            'password' => 'password',
            'plan' => 'starter',
        ]);

        $this->postJson('/api/v1/login', [
            'email' => 'obs@example.com',
            'password' => 'wrong-password',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissingPath('error_reference');
    }

    public function test_login_still_returns_token_when_audit_log_throws(): void
    {
        $user = User::factory()->create([
            'email' => 'audit-boom@example.com',
            'password' => 'password',
            'plan' => 'starter',
        ]);

        // Fires for api_token.created (token observer) and auth.login — both must be fail-open.
        AuditLog::creating(function (): void {
            throw new \RuntimeException('audit log unavailable');
        });

        $this->postJson('/api/v1/login', [
            'email' => 'audit-boom@example.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'email']])
            ->assertJsonPath('user.email', $user->email);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'observatory',
        ]);
    }

    public function test_login_still_returns_token_when_notifier_throws(): void
    {
        $user = User::factory()->create([
            'email' => 'notify-boom@example.com',
            'password' => 'password',
            'plan' => 'starter',
        ]);

        $this->mock(AuthLoginNotifier::class, function ($mock): void {
            $mock->shouldReceive('notify')
                ->once()
                ->andThrow(new \RuntimeException('notifier exploded'));
        });

        $this->postJson('/api/v1/login', [
            'email' => 'notify-boom@example.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonStructure(['token']);
    }

    public function test_login_throttle_returns_json_429_not_redirect(): void
    {
        $user = User::factory()->create([
            'email' => 'throttle@example.com',
            'password' => 'password',
            'plan' => 'starter',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', [
                'email' => 'throttle@example.com',
                'password' => 'password',
            ])->assertOk();
        }

        $this->postJson('/api/v1/login', [
            'email' => 'throttle@example.com',
            'password' => 'password',
        ])
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many login attempts. Please wait a minute.');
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
