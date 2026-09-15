<?php

namespace Tests\Feature;

use App\Models\StatusPage;
use App\Models\UptimeCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UptimeStatusMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_uptime_hub_shows_checks_and_public_status_tabs(): void
    {
        $user = User::factory()->create(['plan' => 'pro', 'email' => 'owner@example.com']);

        UptimeCheck::query()->create([
            'user_id' => $user->id,
            'name' => 'API health',
            'type' => UptimeCheck::TYPE_HTTP,
            'url' => 'https://example.com/health',
            'enabled' => true,
        ]);

        StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'slug' => 'acme-status',
            'is_public' => true,
            'access_token' => 'tokentokentokentokentokentokentoken12',
        ]);

        $this->actingAs($user)
            ->get(route('uptime.index'))
            ->assertOk()
            ->assertSee('Checks')
            ->assertSee('Public status')
            ->assertSee('API health');

        $this->actingAs($user)
            ->get(route('uptime.index', ['tab' => 'pages']))
            ->assertOk()
            ->assertSee('Acme Status')
            ->assertSee('Public');
    }

    public function test_status_pages_index_redirects_into_uptime_hub(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);

        $this->actingAs($user)
            ->get(route('status-pages.index'))
            ->assertRedirect(route('uptime.index', ['tab' => 'pages']));
    }
}
