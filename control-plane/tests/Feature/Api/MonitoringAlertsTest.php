<?php

namespace Tests\Feature\Api;

use App\Models\InAppNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonitoringAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_recent_alerts_requires_authentication(): void
    {
        $this->getJson('/api/v1/monitoring/alerts/recent')
            ->assertUnauthorized();
    }

    public function test_recent_alerts_returns_monitoring_types_for_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        InAppNotification::notify($user->id, 'alert', 'CPU high', 'Server edge at 95%', '/servers/1');
        InAppNotification::notify($user->id, 'deploy.success', 'Deployed', null, null);
        InAppNotification::notify($other->id, 'alert', 'Other', null, null);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/alerts/recent')
            ->assertOk()
            ->assertJsonCount(1, 'alerts')
            ->assertJsonPath('alerts.0.title', 'CPU high')
            ->assertJsonPath('alerts.0.type', 'alert');
    }
}
