<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TeamOnCallSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OnCallController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        if (! $request->user()?->current_team_id) {
            return response()->json([
                'on_call' => null,
                'members' => [],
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

        return response()->json([
            'on_call' => $this->payload($setting),
            'members' => $this->members($access),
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

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'primary_user_id' => ['nullable', 'integer', Rule::in($memberIds)],
            'backup_user_id' => ['nullable', 'integer', Rule::in($memberIds)],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'escalation_minutes' => ['sometimes', 'integer', 'min:5', 'max:240'],
            'notify_channels' => ['sometimes', 'array'],
            'notify_channels.*' => ['string', Rule::in(['email', 'slack', 'discord'])],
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

        if (array_key_exists('enabled', $data)) {
            $setting->enabled = (bool) $data['enabled'];
        }
        if (array_key_exists('primary_user_id', $data)) {
            $setting->primary_user_id = $data['primary_user_id'];
        }
        if (array_key_exists('backup_user_id', $data)) {
            $setting->backup_user_id = $data['backup_user_id'];
        }
        if (array_key_exists('timezone', $data)) {
            $setting->timezone = (string) $data['timezone'];
        }
        if (array_key_exists('escalation_minutes', $data)) {
            $setting->escalation_minutes = (int) $data['escalation_minutes'];
        }
        if (array_key_exists('notify_channels', $data)) {
            $channels = array_values(array_unique($data['notify_channels'] ?? []));
            $setting->notify_channels = $channels !== [] ? $channels : ['email'];
        }

        $setting->save();

        return response()->json([
            'on_call' => $this->payload($setting->fresh()),
            'members' => $this->members($access),
            'status' => 'On-call settings updated.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TeamOnCallSetting $setting): array
    {
        return [
            'enabled' => (bool) $setting->enabled,
            'primary_user_id' => $setting->primary_user_id,
            'backup_user_id' => $setting->backup_user_id,
            'timezone' => $setting->timezone ?: 'UTC',
            'escalation_minutes' => (int) $setting->escalation_minutes,
            'notify_channels' => $setting->channels() ?: ['email'],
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
}
