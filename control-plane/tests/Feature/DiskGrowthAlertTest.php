<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\Server;
use App\Models\User;
use App\Services\AlertEmailDigest;
use App\Services\DiskGrowthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DiskGrowthAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerts_when_mount_will_fill_soon_and_respects_cooldown(): void
    {
        Mail::fake();
        Cache::flush();

        config([
            'stackpilot.metrics.disk_growth.alert_eta_days' => 14,
            'stackpilot.metrics.disk_growth.min_samples' => 3,
            'stackpilot.metrics.disk_growth.min_span_days' => 2,
            'stackpilot.metrics.disk_growth.alert_min_rate_gb_per_day' => 0.1,
            'stackpilot.metrics.disk_growth.alert_cooldown_hours' => 24,
        ]);

        $user = User::factory()->create([
            'plan' => 'starter',
            'email' => 'ops@example.com',
            'alert_channel_email' => true,
            'infra_email_enabled' => true,
        ]);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'prod',
            'host' => '192.0.2.30',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $svc = app(DiskGrowthService::class);
        // +5 GB/day, 20 GB free → ~4 days to full
        for ($i = 0; $i < 6; $i++) {
            $svc->recordDailySnapshots($server, [[
                'mount' => '/',
                'fs' => '/dev/sda1',
                'size_gb' => 100,
                'used_gb' => 50 + ($i * 5),
                'avail_gb' => 50 - ($i * 5),
                'use_percent' => 50 + ($i * 5),
            ]], now()->subDays(5 - $i)->startOfDay());
        }

        $digest = app(AlertEmailDigest::class);
        $svc->checkAndAlert($server, $digest);
        Mail::assertSent(SimpleAlertMail::class, 1);
        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail) {
            return str_contains($mail->subjectLine, 'Disk growth')
                && str_contains($mail->subjectLine, '/');
        });

        $svc->checkAndAlert($server, $digest);
        Mail::assertSent(SimpleAlertMail::class, 1);
    }

    public function test_api_filesystems_includes_growth_fields(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'api',
            'host' => '192.0.2.31',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        \App\Models\ServerMetric::query()->create([
            'server_id' => $server->id,
            'cpu_percent' => 1,
            'ram_used_mb' => 100,
            'ram_total_mb' => 1000,
            'disk_used_gb' => 20,
            'disk_total_gb' => 100,
            'filesystems' => [[
                'fs' => '/dev/sda1',
                'mount' => '/',
                'size_gb' => 100,
                'used_gb' => 20,
                'avail_gb' => 80,
                'use_percent' => 20,
            ]],
            'recorded_at' => now(),
        ]);

        $svc = app(DiskGrowthService::class);
        for ($i = 0; $i < 5; $i++) {
            $svc->recordDailySnapshots($server, [[
                'mount' => '/',
                'fs' => '/dev/sda1',
                'size_gb' => 100,
                'used_gb' => 10 + $i,
                'avail_gb' => 90 - $i,
                'use_percent' => 10 + $i,
            ]], now()->subDays(4 - $i)->startOfDay());
        }

        \Laravel\Sanctum\Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/servers/'.$server->id.'/filesystems')
            ->assertOk()
            ->assertJsonPath('filesystems.0.mount', '/')
            ->assertJsonStructure([
                'filesystems' => [['mount', 'growth_gb_per_day', 'days_until_full', 'trend']],
                'disk_growth',
            ]);
    }

    public function test_fleet_disk_growth_endpoint(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'fleet-a',
            'host' => '192.0.2.40',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $svc = app(DiskGrowthService::class);
        for ($i = 0; $i < 5; $i++) {
            $svc->recordDailySnapshots($server, [[
                'mount' => '/',
                'fs' => '/dev/sda1',
                'size_gb' => 100,
                'used_gb' => 40 + $i,
                'avail_gb' => 60 - $i,
                'use_percent' => 40 + $i,
            ]], now()->subDays(4 - $i)->startOfDay());
        }

        \Laravel\Sanctum\Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/disk-growth')
            ->assertOk()
            ->assertJsonPath('servers_scanned', 1)
            ->assertJsonStructure([
                'lookback_days',
                'alert_eta_days',
                'at_risk',
                'items' => [['server_name', 'mount', 'trend', 'growth_gb_per_day']],
            ]);
    }
}
