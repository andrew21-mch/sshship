<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OnCallEscalation;
use App\Models\OnCallOverride;
use App\Models\OnCallRotation;
use App\Models\OnCallRotationMember;
use App\Models\TeamOnCallSetting;
use App\Models\User;
use App\Services\OnCall\OnCallAlertRouter;
use App\Services\OnCall\OnCallResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OnCallController extends Controller
{
    /** @var list<string> */
    private const CHANNELS = ['email', 'slack', 'discord', 'pagerduty', 'opsgenie', 'webhook', 'sms', 'whatsapp', 'telegram', 'push'];

    public function show(Request $request, OnCallResolver $resolver): JsonResponse
    {
        if (! $request->user()?->current_team_id) {
            return response()->json([
                'on_call' => null,
                'members' => [],
                'rotations' => [],
                'overrides' => [],
                'open_escalations' => [],
                'requires_team' => true,
                'message' => 'On-call is available on team workspaces.',
            ]);
        }

        $access = $this->teamAccess($request);
        $team = $access->activeTeamOrFail();
        $setting = TeamOnCallSetting::query()->firstOrCreate(
            ['team_id' => $team->id],
            [
                'enabled' => false,
                'timezone' => 'UTC',
                'escalation_minutes' => 15,
                'notify_channels' => ['email'],
            ]
        );

        $current = $setting->enabled
            ? $resolver->primary($team->id, $request->user())
            : null;

        return response()->json([
            'on_call' => $this->payload($setting, $current),
            'members' => $this->members($access),
            'rotations' => $this->rotations($team->id),
            'overrides' => $this->overrides($team->id),
            'open_escalations' => $this->openEscalations($team->id),
            'requires_team' => false,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (! $request->user()?->current_team_id) {
            return response()->json([
                'message' => 'On-call requires a team workspace.',
            ], 422);
        }

        $access = $this->teamAccess($request);

        if (! $access->canManageActiveWorkspace()) {
            abort(403, 'Only workspace owners/admins can manage on-call.');
        }

        $team = $access->activeTeamOrFail();
        $memberIds = $access->teamMembers()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $rotationIds = OnCallRotation::query()->where('team_id', $team->id)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'primary_user_id' => ['nullable', 'integer', Rule::in($memberIds)],
            'backup_user_id' => ['nullable', 'integer', Rule::in($memberIds)],
            'active_rotation_id' => ['nullable', 'integer', Rule::in($rotationIds)],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'escalation_minutes' => ['sometimes', 'integer', 'min:5', 'max:240'],
            'notify_channels' => ['sometimes', 'array'],
            'notify_channels.*' => ['string', Rule::in(self::CHANNELS)],
        ]);

        if (($data['primary_user_id'] ?? null) && ($data['backup_user_id'] ?? null)
            && (int) $data['primary_user_id'] === (int) $data['backup_user_id']) {
            return response()->json([
                'message' => 'Primary and backup on-call users must be different.',
            ], 422);
        }

        $setting = TeamOnCallSetting::query()->firstOrCreate(
            ['team_id' => $team->id],
            [
                'enabled' => false,
                'timezone' => 'UTC',
                'escalation_minutes' => 15,
                'notify_channels' => ['email'],
            ]
        );

        foreach (['enabled', 'primary_user_id', 'backup_user_id', 'active_rotation_id', 'timezone', 'escalation_minutes'] as $key) {
            if (array_key_exists($key, $data)) {
                $setting->{$key} = $data[$key];
            }
        }
        if (array_key_exists('notify_channels', $data)) {
            $channels = array_values(array_unique($data['notify_channels'] ?? []));
            $setting->notify_channels = $channels !== [] ? $channels : ['email'];
        }

        $setting->save();

        return response()->json([
            'on_call' => $this->payload($setting->fresh()),
            'members' => $this->members($access),
            'rotations' => $this->rotations($team->id),
            'overrides' => $this->overrides($team->id),
            'open_escalations' => $this->openEscalations($team->id),
            'status' => 'On-call settings updated.',
        ]);
    }

    public function storeRotation(Request $request): JsonResponse
    {
        $access = $this->requireManage($request);
        $team = $access->activeTeamOrFail();
        $memberIds = $access->teamMembers()->pluck('id')->map(fn ($id) => (int) $id)->all();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'handoff_weekday' => ['nullable', 'integer', 'min:1', 'max:7'],
            'handoff_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}$/'],
            'rotation_days' => ['nullable', 'integer', 'min:1', 'max:28'],
            'anchor_at' => ['nullable', 'date'],
            'enabled' => ['nullable', 'boolean'],
            'member_user_ids' => ['required', 'array', 'min:1'],
            'member_user_ids.*' => ['integer', Rule::in($memberIds)],
        ]);

        $rotation = DB::transaction(function () use ($team, $data, $request) {
            $rotation = OnCallRotation::query()->create([
                'team_id' => $team->id,
                'name' => $data['name'],
                'enabled' => $request->boolean('enabled', true),
                'timezone' => $data['timezone'] ?? 'UTC',
                'handoff_weekday' => (int) ($data['handoff_weekday'] ?? 1),
                'handoff_time' => $data['handoff_time'] ?? '09:00',
                'rotation_days' => (int) ($data['rotation_days'] ?? 7),
                'anchor_at' => $data['anchor_at'] ?? now(),
            ]);

            foreach (array_values($data['member_user_ids']) as $i => $userId) {
                OnCallRotationMember::query()->create([
                    'on_call_rotation_id' => $rotation->id,
                    'user_id' => $userId,
                    'position' => $i,
                ]);
            }

            return $rotation;
        });

        return response()->json([
            'rotation' => $this->rotationPayload($rotation->fresh('members.user')),
            'status' => 'Rotation created.',
        ], 201);
    }

    public function updateRotation(Request $request, OnCallRotation $rotation): JsonResponse
    {
        $access = $this->requireManage($request);
        $team = $access->activeTeamOrFail();
        abort_unless((int) $rotation->team_id === (int) $team->id, 404);

        $memberIds = $access->teamMembers()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:128'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'handoff_weekday' => ['nullable', 'integer', 'min:1', 'max:7'],
            'handoff_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}$/'],
            'rotation_days' => ['nullable', 'integer', 'min:1', 'max:28'],
            'anchor_at' => ['nullable', 'date'],
            'enabled' => ['nullable', 'boolean'],
            'member_user_ids' => ['sometimes', 'array', 'min:1'],
            'member_user_ids.*' => ['integer', Rule::in($memberIds)],
        ]);

        DB::transaction(function () use ($rotation, $data, $request) {
            foreach (['name', 'timezone', 'handoff_weekday', 'handoff_time', 'rotation_days', 'anchor_at'] as $key) {
                if (array_key_exists($key, $data)) {
                    $rotation->{$key} = $data[$key];
                }
            }
            if ($request->exists('enabled')) {
                $rotation->enabled = $request->boolean('enabled');
            }
            $rotation->save();

            if (array_key_exists('member_user_ids', $data)) {
                $rotation->members()->delete();
                foreach (array_values($data['member_user_ids']) as $i => $userId) {
                    OnCallRotationMember::query()->create([
                        'on_call_rotation_id' => $rotation->id,
                        'user_id' => $userId,
                        'position' => $i,
                    ]);
                }
            }
        });

        return response()->json([
            'rotation' => $this->rotationPayload($rotation->fresh('members.user')),
            'status' => 'Rotation updated.',
        ]);
    }

    public function destroyRotation(Request $request, OnCallRotation $rotation): JsonResponse
    {
        $access = $this->requireManage($request);
        $team = $access->activeTeamOrFail();
        abort_unless((int) $rotation->team_id === (int) $team->id, 404);

        TeamOnCallSetting::query()
            ->where('team_id', $team->id)
            ->where('active_rotation_id', $rotation->id)
            ->update(['active_rotation_id' => null]);

        $rotation->delete();

        return response()->json(['status' => 'Rotation deleted.']);
    }

    public function storeOverride(Request $request): JsonResponse
    {
        $access = $this->requireManage($request);
        $team = $access->activeTeamOrFail();
        $memberIds = $access->teamMembers()->pluck('id')->map(fn ($id) => (int) $id)->all();

        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($memberIds)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $override = OnCallOverride::query()->create([
            'team_id' => $team->id,
            'user_id' => $data['user_id'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'reason' => $data['reason'] ?? null,
            'created_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'override' => $this->overridePayload($override->load('user')),
            'status' => 'Override created.',
        ], 201);
    }

    public function destroyOverride(Request $request, OnCallOverride $override): JsonResponse
    {
        $access = $this->requireManage($request);
        $team = $access->activeTeamOrFail();
        abort_unless((int) $override->team_id === (int) $team->id, 404);
        $override->delete();

        return response()->json(['status' => 'Override removed.']);
    }

    public function acknowledge(Request $request, OnCallEscalation $escalation, OnCallAlertRouter $router): JsonResponse
    {
        $access = $this->teamAccess($request);
        $team = $access->activeTeamOrFail();
        abort_unless((int) $escalation->team_id === (int) $team->id, 404);

        $row = $router->acknowledge($escalation, $request->user());

        return response()->json([
            'escalation' => $this->escalationPayload($row),
            'status' => 'Alert acknowledged — escalation stopped.',
        ]);
    }

    private function requireManage(Request $request): \App\Services\TeamAccess
    {
        if (! $request->user()?->current_team_id) {
            abort(422, 'On-call requires a team workspace.');
        }
        $access = $this->teamAccess($request);
        if (! $access->canManageActiveWorkspace()) {
            abort(403, 'Only workspace owners/admins can manage on-call.');
        }

        return $access;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TeamOnCallSetting $setting, ?User $current = null): array
    {
        return [
            'enabled' => (bool) $setting->enabled,
            'primary_user_id' => $setting->primary_user_id,
            'backup_user_id' => $setting->backup_user_id,
            'active_rotation_id' => $setting->active_rotation_id,
            'timezone' => $setting->timezone ?: 'UTC',
            'escalation_minutes' => (int) $setting->escalation_minutes,
            'notify_channels' => $setting->channels() ?: ['email'],
            'current_user_id' => $current?->id,
            'current_user_name' => $current?->name,
        ];
    }

    /**
     * @return list<array{id:int,name:string,email:string}>
     */
    private function members(\App\Services\TeamAccess $access): array
    {
        return $access->teamMembers()
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'email' => (string) $u->email,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rotations(int $teamId): array
    {
        return OnCallRotation::query()
            ->with('members.user')
            ->where('team_id', $teamId)
            ->orderBy('name')
            ->get()
            ->map(fn (OnCallRotation $r) => $this->rotationPayload($r))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function rotationPayload(OnCallRotation $rotation): array
    {
        return [
            'id' => $rotation->id,
            'name' => $rotation->name,
            'enabled' => (bool) $rotation->enabled,
            'timezone' => $rotation->timezone,
            'handoff_weekday' => (int) $rotation->handoff_weekday,
            'handoff_time' => $rotation->handoff_time,
            'rotation_days' => (int) $rotation->rotation_days,
            'anchor_at' => $rotation->anchor_at?->toIso8601String(),
            'member_user_ids' => $rotation->members->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all(),
            'members' => $rotation->members->map(fn (OnCallRotationMember $m) => [
                'user_id' => (int) $m->user_id,
                'position' => (int) $m->position,
                'name' => $m->user?->name,
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function overrides(int $teamId): array
    {
        return OnCallOverride::query()
            ->with('user')
            ->where('team_id', $teamId)
            ->where('ends_at', '>', now()->subDay())
            ->orderBy('starts_at')
            ->limit(50)
            ->get()
            ->map(fn (OnCallOverride $o) => $this->overridePayload($o))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function overridePayload(OnCallOverride $override): array
    {
        return [
            'id' => $override->id,
            'user_id' => (int) $override->user_id,
            'user_name' => $override->user?->name,
            'starts_at' => $override->starts_at?->toIso8601String(),
            'ends_at' => $override->ends_at?->toIso8601String(),
            'reason' => $override->reason,
            'active' => $override->isActiveAt(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function openEscalations(int $teamId): array
    {
        return OnCallEscalation::query()
            ->where('team_id', $teamId)
            ->whereNull('resolved_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (OnCallEscalation $e) => $this->escalationPayload($e))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function escalationPayload(OnCallEscalation $e): array
    {
        return [
            'id' => $e->id,
            'source_type' => $e->source_type,
            'source_id' => $e->source_id,
            'title' => $e->title,
            'body' => $e->body,
            'link' => $e->link,
            'primary_user_id' => $e->primary_user_id,
            'backup_user_id' => $e->backup_user_id,
            'escalation_minutes' => (int) $e->escalation_minutes,
            'primary_notified_at' => $e->primary_notified_at?->toIso8601String(),
            'backup_notified_at' => $e->backup_notified_at?->toIso8601String(),
            'acknowledged_at' => $e->acknowledged_at?->toIso8601String(),
            'acknowledged_by_user_id' => $e->acknowledged_by_user_id,
            'created_at' => $e->created_at?->toIso8601String(),
        ];
    }
}
