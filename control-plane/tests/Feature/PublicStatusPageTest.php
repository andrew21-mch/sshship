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
use Illuminate\Support\Facades\DB;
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
            ->assertSee('No incidents in this period.')
            ->assertSee('data-theme-toggle', false);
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

    public function test_public_status_page_ignores_invalid_legacy_timestamps(): void
    {
        $user = User::factory()->create();
        $team = Team::query()->create([
            'owner_id' => $user->id,
            'name' => 'Gamma Team',
            'slug' => 'gamma-team',
        ]);

        $page = StatusPage::query()->create([
            'user_id' => $user->id,
            'team_id' => $team->id,
            'name' => 'Gamma Status',
            'slug' => 'gamma-status',
            'is_public' => true,
        ]);

        $check = UptimeCheck::query()->create([
            'user_id' => $user->id,
            'team_id' => $team->id,
            'name' => 'Workers',
            'type' => UptimeCheck::TYPE_TCP,
            'host' => '127.0.0.1',
            'port' => 443,
        ]);

        StatusPageItem::query()->create([
            'status_page_id' => $page->id,
            'uptime_check_id' => $check->id,
            'sort_order' => 1,
        ]);

        DB::table('uptime_check_results')->insert([
            'uptime_check_id' => $check->id,
            'status' => 'down',
            'checked_at' => '0000-00-00 00:00:00',
        ]);

        DB::table('uptime_incidents')->insert([
            'uptime_check_id' => $check->id,
            'status' => 'resolved',
            'started_at' => '0000-00-00 00:00:00',
            'resolved_at' => '0000-00-00 00:00:00',
            'last_error_message' => 'Legacy broken timestamp row',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('status.show', $page->slug))
            ->assertOk()
            ->assertSee('Gamma Status')
            ->assertSee('Workers')
            ->assertSee('Unknown start time')
            ->assertSee('Legacy broken timestamp row');
    }

    public function test_marketing_layout_json_ld_is_not_broken_by_blade_context_directive(): void
    {
        $html = view('layouts.marketing', [
            'title' => 'Status test',
        ])->render();

        $this->assertStringContainsString('"@context":"https://schema.org"', preg_replace('/\s+/', '', $html) ?: '');
        $this->assertStringNotContainsString('__contextArgs', $html);
    }
}
