<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WebPushSubscription;
use App\Services\AlertChannels;
use App\Services\WebPush\Base64Url;
use App\Services\WebPush\Ec;
use App\Services\WebPush\VapidKeys;
use App\Services\WebPush\WebPushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebPushAlertsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array{public: string, key: \OpenSSLAsymmetricKey, auth: string}> */
    private array $browserKeys = [];

    public function test_subscribing_stores_device_and_turns_push_on(): void
    {
        $user = User::factory()->create(['alert_channel_push' => false]);
        $sub = $this->browserSubscription('https://fcm.googleapis.com/fcm/send/abc');

        $this->actingAs($user)
            ->postJson(route('push.subscribe'), $sub)
            ->assertCreated()
            ->assertJsonPath('available', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('devices.0.current', true);

        $this->assertTrue((bool) $user->fresh()->alert_channel_push);
        $this->assertSame(1, WebPushSubscription::query()->where('user_id', $user->id)->count());

        // Public key is a valid uncompressed P-256 point the browser can use.
        $this->assertSame(65, strlen(Base64Url::decode(app(VapidKeys::class)->publicKey())));
    }

    public function test_invalid_browser_keys_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('push.subscribe'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
            'keys' => ['p256dh' => 'short', 'auth' => 'short'],
        ])->assertStatus(422);
    }

    public function test_alert_sent_to_slack_also_pushes_to_owner_and_subscribed_teammate(): void
    {
        Http::fake(['*' => Http::response('', 201)]);

        [$owner, $mate, $server] = $this->teamWithServer();
        $this->subscribe($owner, 'https://push.example.com/owner');
        $this->subscribe($mate, 'https://push.example.com/mate');

        app(AlertChannels::class)->notifyChat($owner, "Server down\nweb-1 stopped answering", $server, 'infra.down.'.$server->id, [
            'title' => 'Server down',
            'body' => 'web-1 stopped answering',
            'severity' => 'critical',
        ]);

        $pushes = $this->recordedPushes();
        $this->assertCount(2, $pushes);
        foreach ($pushes as $request) {
            $this->assertSame('aes128gcm', $request->header('Content-Encoding')[0]);
            $this->assertSame('high', $request->header('Urgency')[0]);
            $this->assertStringStartsWith('vapid t=', $request->header('Authorization')[0]);
        }

        // Owner can decrypt their notification and it reads like an alert.
        $ownerPush = collect($pushes)->first(fn (Request $r) => $r->url() === 'https://push.example.com/owner');
        $payload = json_decode($this->decrypt($ownerPush->body(), 'https://push.example.com/owner'), true);
        $this->assertSame('🔴 Critical · Server down', $payload['title']);
        $this->assertStringContainsString('web-1 stopped answering', $payload['body']);
        $this->assertSame(route('servers.show', $server), $payload['url']);

        // Same alert again within minutes: no duplicate buzz.
        app(AlertChannels::class)->notifyChat($owner, "Server down\nstill down", $server, 'infra.down.'.$server->id, ['severity' => 'critical']);
        $this->assertCount(2, $this->recordedPushes());
    }

    public function test_severity_preference_filters_warnings(): void
    {
        Http::fake(['*' => Http::response('', 201)]);
        $critOnly = User::factory()->create(['alert_push_min_severity' => 'critical']);
        $all = User::factory()->create(['alert_push_min_severity' => 'warning']);
        $this->subscribe($critOnly, 'https://push.example.com/crit');
        $this->subscribe($all, 'https://push.example.com/all');

        foreach ([$critOnly, $all] as $u) {
            app(AlertChannels::class)->notifyChat($u, 'High CPU', null, 'cpu.'.$u->id, ['severity' => 'warning']);
        }

        $urls = collect($this->recordedPushes())->map(fn (Request $r) => $r->url())->all();
        $this->assertSame(['https://push.example.com/all'], $urls);
    }

    public function test_expired_subscription_is_removed(): void
    {
        Http::fake(['*' => Http::response('', 410)]);
        $user = User::factory()->create();
        $this->subscribe($user, 'https://push.example.com/gone');

        app(AlertChannels::class)->notifyChat($user, 'Disk full', null, 'disk.1', ['severity' => 'critical']);

        $this->assertSame(0, WebPushSubscription::query()->count());
    }

    public function test_test_notification_requires_a_device(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('push.test'))->assertStatus(422);
    }

    public function test_preferences_update(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson(route('push.preferences'), ['min_severity' => 'warning', 'recoveries' => false])
            ->assertOk()
            ->assertJsonPath('min_severity', 'warning')
            ->assertJsonPath('recoveries', false);
    }

    public function test_service_worker_can_rotate_subscription_with_old_endpoint_only(): void
    {
        $user = User::factory()->create();
        $this->subscribe($user, 'https://push.example.com/old');
        $new = $this->browserSubscription('https://push.example.com/new');

        $this->postJson(route('push.resubscribe'), ['old_endpoint' => 'https://push.example.com/unknown', 'subscription' => $new])
            ->assertNotFound();

        $this->postJson(route('push.resubscribe'), ['old_endpoint' => 'https://push.example.com/old', 'subscription' => $new])
            ->assertOk();

        $row = WebPushSubscription::query()->sole();
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame('https://push.example.com/new', $row->endpoint);
    }

    public function test_cannot_remove_someone_elses_device(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->subscribe($owner, 'https://push.example.com/mine');
        $sub = WebPushSubscription::query()->sole();

        $this->actingAs($other)->deleteJson(route('push.devices.destroy', $sub))->assertNotFound();
        $this->assertSame(1, WebPushSubscription::query()->count());
    }

    public function test_alert_delivery_page_shows_push_card(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);

        $this->actingAs($user)
            ->get(route('monitoring.index', ['settings' => 1]))
            ->assertOk()
            ->assertSee('Push notifications')
            ->assertSee('data-push-card', false);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @return array{0: User, 1: User, 2: Server}
     */
    private function teamWithServer(): array
    {
        $owner = User::factory()->create();
        $mate = User::factory()->create();
        $outsider = User::factory()->create();
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => 'Ops', 'slug' => 'ops-'.uniqid(), 'plan' => 'pro']);
        foreach ([[$owner, TeamMember::ROLE_OWNER], [$mate, TeamMember::ROLE_DEVELOPER]] as [$u, $role]) {
            TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $u->id, 'role' => $role, 'accepted_at' => now()]);
        }
        $this->subscribe($outsider, 'https://push.example.com/outsider');

        $server = Server::create([
            'user_id' => $owner->id,
            'team_id' => $team->id,
            'name' => 'web-1',
            'host' => 'web-1.example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);

        return [$owner, $mate, $server];
    }

    private function subscribe(User $user, string $endpoint): void
    {
        $this->actingAs($user)->postJson(route('push.subscribe'), $this->browserSubscription($endpoint))->assertCreated();
        $user->refresh();
    }

    /**
     * @return array{endpoint: string, keys: array{p256dh: string, auth: string}}
     */
    private function browserSubscription(string $endpoint): array
    {
        $pair = Ec::generate();
        $auth = random_bytes(16);
        $this->browserKeys[$endpoint] = ['public' => $pair['public'], 'key' => $pair['key'], 'auth' => $auth];

        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => Base64Url::encode($pair['public']), 'auth' => Base64Url::encode($auth)]];
    }

    /**
     * @return list<Request>
     */
    private function recordedPushes(): array
    {
        return Http::recorded()
            ->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => str_starts_with($r->url(), 'https://push.example.com/'))
            ->values()
            ->all();
    }

    /** Browser-side RFC 8291 decryption, to prove the payload is readable by the subscriber. */
    private function decrypt(string $body, string $endpoint): string
    {
        $ua = $this->browserKeys[$endpoint];
        $salt = substr($body, 0, 16);
        $idLen = ord($body[20]);
        $asPublic = substr($body, 21, $idLen);
        $cipher = substr($body, 21 + $idLen);

        $ecdh = Ec::sharedSecret($ua['key'], Ec::publicKeyFromRaw($asPublic));
        $prkKey = hash_hmac('sha256', $ecdh, $ua['auth'], true);
        $ikm = hash_hmac('sha256', "WebPush: info\0".$ua['public'].$asPublic."\x01", $prkKey, true);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($cipher, -16));
        $this->assertNotFalse($plain);

        // Strip the RFC 8188 last-record delimiter (and any padding after it).
        return substr($plain, 0, strrpos($plain, "\x02"));
    }
}
