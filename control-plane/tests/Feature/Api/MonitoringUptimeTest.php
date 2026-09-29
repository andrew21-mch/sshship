<?php

namespace Tests\Feature\Api;

use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonitoringUptimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_uptime_index_requires_authentication(): void
    {
        $this->getJson('/api/v1/monitoring/uptime')
            ->assertUnauthorized();
    }

    public function test_uptime_index_lists_workspace_checks_with_latest_result(): void
    {
        $user = User::factory()->create();
        $check = UptimeCheck::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Homepage',
            'enabled' => true,
            'type' => UptimeCheck::TYPE_HTTP,
            'url' => 'https://example.com',
            'expected_status' => 200,
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'failure_threshold' => 3,
            'recovery_threshold' => 1,
        ]);

        UptimeCheckResult::query()->create([
            'uptime_check_id' => $check->id,
            'status' => 'up',
            'latency_ms' => 42,
            'http_status' => 200,
            'checked_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/uptime')
            ->assertOk()
            ->assertJsonPath('checks.0.name', 'Homepage')
            ->assertJsonPath('checks.0.latest.status', 'up')
            ->assertJsonPath('checks.0.latest.latency_ms', 42);
    }

    public function test_uptime_show_includes_history_and_latency_buckets(): void
    {
        $user = User::factory()->create();
        $check = UptimeCheck::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'API',
            'enabled' => true,
            'type' => UptimeCheck::TYPE_HTTP,
            'url' => 'https://example.com/health',
            'expected_status' => 200,
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'failure_threshold' => 3,
            'recovery_threshold' => 1,
        ]);

        UptimeCheckResult::query()->create([
            'uptime_check_id' => $check->id,
            'status' => 'up',
            'latency_ms' => 55,
            'http_status' => 200,
            'checked_at' => now()->subMinutes(5),
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/uptime/'.$check->id)
            ->assertOk()
            ->assertJsonPath('check.name', 'API')
            ->assertJsonPath('history_24h.bucket_minutes', 30)
            ->assertJsonPath('latency_24h.bucket_minutes', 30)
            ->assertJsonCount(48, 'history_24h.buckets');
    }
}
