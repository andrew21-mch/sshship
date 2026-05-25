<?php

namespace Tests\Feature;

use App\Models\StatusPage;
use App\Models\StatusPageItem;
use App\Models\Team;
use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicStatusPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_status_page_renders_even_without_checks(): void
    {
        $user = User::factory()->create();
        $team = Team::query()->create([
            'owner_id' => $user->id,
            'name' => 'Acme Team',
            'slug' => 'acme-team',
        ]);

        $page = StatusPage::query()->create([
            'user_id' => $user->id,
            'team_id' => $team->id,
            'name' => 'Acme Status',
            'slug' => 'acme-status',
            'is_public' => true,
        ]);

        $this->get(route('status.show', $page->slug))
            ->assertOk()
            ->assertSee('Acme Status')
            ->assertSee('No incidents in this period.');
    }

    public function test_public_status_page_renders_with_check_history_and_incidents(): void
    {
        $user = User::factory()->create();
        $team = Team::query()->create([
            'owner_id' => $user->id,
            'name' => 'Beta Team',
            'slug' => 'beta-team',
        ]);

        $page = StatusPage::query()->create([
            'user_id' => $user->id,
            'team_id' => $team->id,
            'name' => 'Beta Status',
            'slug' => 'beta-status',
            'is_public' => true,
        ]);

        $check = UptimeCheck::query()->create([
            'user_id' => $user->id,
            'team_id' => $team->id,
            'name' => 'API',
            'type' => UptimeCheck::TYPE_HTTP,
            'url' => 'https://example.com/health',
        ]);

        StatusPageItem::query()->create([
            'status_page_id' => $page->id,
            'uptime_check_id' => $check->id,
            'sort_order' => 1,
        ]);

        UptimeCheckResult::query()->create([
            'uptime_check_id' => $check->id,
            'status' => 'up',
            'checked_at' => now()->subMinutes(5),
        ]);

        UptimeIncident::query()->create([
            'uptime_check_id' => $check->id,
            'status' => 'resolved',
            'started_at' => now()->subHour(),
            'resolved_at' => now()->subMinutes(45),
            'last_error_message' => 'Timeout while reaching upstream',
        ]);

        $this->get(route('status.show', $page->slug))
            ->assertOk()
            ->assertSee('Beta Status')
            ->assertSee('API')
            ->assertSee('Timeout while reaching upstream');
    }
}
