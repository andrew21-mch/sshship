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
}
