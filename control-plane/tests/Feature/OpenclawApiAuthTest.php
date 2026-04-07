<?php

namespace Tests\Feature;

use App\Models\OpenclawToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenclawApiAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_openclaw_api_rejects_missing_token(): void
    {
        $this->getJson('/api/openclaw/projects')
            ->assertStatus(401);
    }

    public function test_openclaw_api_allows_valid_token_with_read_ability(): void
    {
        $user = User::factory()->create();

        $raw = 'oc_test_token_123';
        OpenclawToken::create([
            'name' => 'test',
            'token_hash' => hash('sha256', $raw),
            'abilities' => ['read'],
            'user_id' => $user->id,
            'team_id' => null,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$raw)
            ->getJson('/api/openclaw/projects')
            ->assertStatus(200);
    }
}

