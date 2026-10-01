<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AlertMuteWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlertMuteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $teamId = $user->current_team_id;

        $windows = AlertMuteWindow::query()
            ->where(function ($q) use ($user, $teamId) {
                $q->where('user_id', $user->id);
                if ($teamId) {
                    $q->orWhere('team_id', $teamId);
                }
            })
            ->where('ends_at', '>', now()->subDay())
            ->orderByDesc('starts_at')
            ->limit(50)
            ->get()
            ->map(fn (AlertMuteWindow $w) => $this->payload($w));

        return response()->json([
            'mute_until' => $user->alert_mute_until?->toIso8601String(),
            'windows' => $windows,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $access = $this->teamAccess($request);
        $data = $request->validate([
            'scope' => ['required', 'string', Rule::in(['all', 'uptime', 'infra', 'project_health'])],
            'reason' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'team_wide' => ['sometimes', 'boolean'],
        ]);

        $teamWide = $request->boolean('team_wide');
        if ($teamWide) {
            if (! $request->user()->current_team_id || ! $access->canManageActiveWorkspace()) {
                abort(403, 'Only workspace admins can create team-wide mute windows.');
            }
        }

        $window = AlertMuteWindow::query()->create([
            'team_id' => $teamWide ? $request->user()->current_team_id : null,
            'user_id' => $teamWide ? null : $request->user()->id,
            'scope' => $data['scope'],
            'reason' => $data['reason'] ?? null,
            'starts_at' => $data['starts_at'] ?? now(),
            'ends_at' => $data['ends_at'],
            'created_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'window' => $this->payload($window),
            'status' => 'Mute window created.',
        ], 201);
    }

    public function destroy(Request $request, AlertMuteWindow $mute): JsonResponse
    {
        $user = $request->user();
        $owns = (int) $mute->user_id === (int) $user->id;
        $teamOk = $mute->team_id
            && (int) $mute->team_id === (int) $user->current_team_id
            && $this->teamAccess($request)->canManageActiveWorkspace();

        abort_unless($owns || $teamOk, 403);
        $mute->delete();

        return response()->json(['status' => 'Mute window removed.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AlertMuteWindow $w): array
    {
        return [
            'id' => $w->id,
            'team_id' => $w->team_id,
            'user_id' => $w->user_id,
            'scope' => $w->scope,
            'reason' => $w->reason,
            'starts_at' => $w->starts_at?->toIso8601String(),
            'ends_at' => $w->ends_at?->toIso8601String(),
            'active' => $w->starts_at <= now() && $w->ends_at > now(),
        ];
    }
}
