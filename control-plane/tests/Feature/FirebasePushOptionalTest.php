<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FirebasePush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FirebasePushOptionalTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_delivery_reports_firebase_disabled_without_config(): void
    {
        config([
            'firebase.project_id' => null,
            'firebase.credentials' => null,
            'firebase.credentials_json' => null,
            'firebase.web.api_key' => null,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/alert-delivery')
            ->assertOk()
            ->assertJsonPath('delivery.firebase_configured', false)
            ->assertJsonPath('delivery.firebase_web', null)
            ->assertJsonPath('delivery.alert_channel_push', false);
    }

    public function test_push_device_register_returns_503_when_unconfigured(): void
    {
        config([
            'firebase.project_id' => null,
            'firebase.credentials_json' => null,
            'firebase.web.api_key' => null,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user, ['read']);

        $this->postJson('/api/v1/monitoring/push-devices', [
            'token' => str_repeat('a', 40),
            'platform' => 'web',
        ])->assertStatus(503);
    }

    public function test_firebase_push_send_is_noop_without_config(): void
    {
        config([
            'firebase.project_id' => null,
            'firebase.credentials_json' => null,
        ]);

        $user = User::factory()->create(['alert_channel_push' => true]);
        app(FirebasePush::class)->send($user, 'Test', 'Body');

        $this->assertFalse(app(FirebasePush::class)->serverConfigured());
    }

    public function test_enabling_push_channel_without_any_push_backend_is_forced_off(): void
    {
        config([
            'webpush.enabled' => false,
            'firebase.project_id' => null,
            'firebase.credentials_json' => null,
            'firebase.web.api_key' => null,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user, ['read']);

        $this->putJson('/api/v1/monitoring/alert-delivery', [
            'alert_channel_push' => true,
        ])->assertOk()
            ->assertJsonPath('delivery.alert_channel_push', false);

        $this->assertFalse((bool) $user->fresh()->alert_channel_push);
    }
}
