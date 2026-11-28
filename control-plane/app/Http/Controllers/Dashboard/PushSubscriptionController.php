<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WebPushSubscription;
use App\Services\WebPush\Base64Url;
use App\Services\WebPush\PushAlerts;
use App\Services\WebPush\VapidKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Browser / phone push subscriptions for alerts. Used by the dashboard (session) and the API (Sanctum).
 */
class PushSubscriptionController extends Controller
{
    public function __construct(
        private readonly VapidKeys $vapid,
        private readonly PushAlerts $push,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->state($request->user(), $request->query('endpoint')));
    }

    public function subscribe(Request $request): JsonResponse
    {
        abort_unless($this->vapid->available(), 503, 'Push notifications are turned off on this server.');

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:2048'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        if (\strlen(Base64Url::decode($data['keys']['p256dh'])) !== 65 || \strlen(Base64Url::decode($data['keys']['auth'])) < 16) {
            return response()->json(['message' => 'This browser sent an invalid push subscription. Try again.'], 422);
        }

        $user = $request->user();
        $hash = WebPushSubscription::hashEndpoint($data['endpoint']);

        WebPushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => $hash],
            [
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'device_label' => $data['label'] ?? $this->guessLabel((string) $request->userAgent()),
                'user_agent' => $request->userAgent() ? Str::limit($request->userAgent(), 500, '') : null,
                'failures' => 0,
            ],
        );

        // Subscribing is the opt-in: turn the push channel on for this account.
        if (! $user->alert_channel_push) {
            $user->forceFill(['alert_channel_push' => true])->save();
        }

        return response()->json($this->state($user->fresh(), $data['endpoint']), 201);
    }

    public function resubscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'old_endpoint' => ['required', 'string', 'max:2048'],
            'subscription.endpoint' => ['required', 'string', 'url:https', 'max:2048'],
            'subscription.keys.p256dh' => ['required', 'string', 'max:255'],
            'subscription.keys.auth' => ['required', 'string', 'max:255'],
        ]);

        $existing = WebPushSubscription::query()
            ->where('endpoint_hash', WebPushSubscription::hashEndpoint($data['old_endpoint']))
            ->first();
        if (! $existing) {
            return response()->json(['message' => 'Unknown subscription.'], 404);
        }

        $sub = $data['subscription'];
        $newHash = WebPushSubscription::hashEndpoint($sub['endpoint']);
        WebPushSubscription::query()
            ->where('endpoint_hash', $newHash)
            ->whereKeyNot($existing->id)
            ->delete();

        $existing->forceFill([
            'endpoint' => $sub['endpoint'],
            'endpoint_hash' => $newHash,
            'public_key' => $sub['keys']['p256dh'],
            'auth_token' => $sub['keys']['auth'],
            'failures' => 0,
        ])->save();

        return response()->json(['status' => 'ok']);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);
        $user = $request->user();

        WebPushSubscription::query()
            ->where('user_id', $user->id)
            ->where('endpoint_hash', WebPushSubscription::hashEndpoint($data['endpoint']))
            ->delete();

        return response()->json($this->state($user, null));
    }

    public function destroy(Request $request, WebPushSubscription $subscription): JsonResponse
    {
        abort_unless((int) $subscription->user_id === (int) $request->user()->id, 404);
        $subscription->delete();

        return response()->json($this->state($request->user(), $request->input('endpoint')));
    }

    public function preferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'min_severity' => ['sometimes', 'string', Rule::in(['critical', 'warning'])],
            'recoveries' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $user->forceFill(array_filter([
            'alert_channel_push' => $data['enabled'] ?? null,
            'alert_push_min_severity' => $data['min_severity'] ?? null,
            'alert_push_recoveries' => $data['recoveries'] ?? null,
        ], fn ($v) => $v !== null))->save();

        return response()->json($this->state($user->fresh(), $request->input('endpoint')));
    }

    public function test(Request $request): JsonResponse
    {
        $user = $request->user();

        $count = $this->push->deliverToUser($user, null, [
            'title' => 'Push notifications are working',
            'body' => 'This is what a critical alert will look like. Tap it to open sshship.',
            'severity' => 'critical',
            'link' => route('monitoring.index', ['settings' => 1]),
            'dedupe_key' => 'test-'.Str::random(8),
        ], force: true);

        if ($count === 0) {
            return response()->json([
                'message' => 'No device received it. Turn on notifications in this browser first, then try again.',
            ], 422);
        }

        return response()->json([
            'status' => $count === 1 ? 'Test sent to 1 device.' : "Test sent to {$count} devices.",
            'sent' => $count,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(User $user, ?string $currentEndpoint): array
    {
        $currentHash = $currentEndpoint ? WebPushSubscription::hashEndpoint((string) $currentEndpoint) : null;

        return [
            'available' => $this->vapid->available(),
            'public_key' => $this->vapid->available() ? $this->vapid->publicKey() : null,
            'enabled' => (bool) $user->alert_channel_push,
            'min_severity' => in_array($user->alert_push_min_severity, ['critical', 'warning'], true) ? $user->alert_push_min_severity : 'critical',
            'recoveries' => (bool) ($user->alert_push_recoveries ?? true),
            'devices' => WebPushSubscription::query()
                ->where('user_id', $user->id)
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn (WebPushSubscription $s) => [
                    'id' => $s->id,
                    'label' => $s->device_label ?: 'Browser',
                    'current' => $currentHash !== null && hash_equals($s->endpoint_hash, $currentHash),
                    'last_success_at' => $s->last_success_at?->toIso8601String(),
                    'last_success_human' => $s->last_success_at?->diffForHumans(),
                    'added_human' => $s->created_at?->diffForHumans(),
                ])
                ->values()
                ->all(),
        ];
    }

    private function guessLabel(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'CriOS/'), str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS X') => 'Mac',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$browser} on {$os}" : $browser;
    }
}
