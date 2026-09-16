<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ServerGroup;
use App\Rules\WebhookUrl;
use App\Services\ServerGroupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServerGroupWebController extends Controller
{
    public function __construct(
        private readonly ServerGroupService $groups,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ]);

        $group = $this->groups->create($request->user(), $data['name']);

        return back()->with('status', 'Group "'.$group->name.'" created.');
    }

    public function update(Request $request, ServerGroup $serverGroup): RedirectResponse
    {
        $this->authorizeGroupManage($request, $serverGroup);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'alerts_override' => ['sometimes', 'boolean'],
            'alert_channel_email' => ['sometimes', 'boolean'],
            'alert_channel_slack' => ['sometimes', 'boolean'],
            'alert_channel_discord' => ['sometimes', 'boolean'],
            'alert_email' => ['nullable', 'email', 'max:255'],
            'alert_slack_webhook' => ['nullable', 'string', 'max:2048', new WebhookUrl('slack')],
            'alert_discord_webhook' => ['nullable', 'string', 'max:2048', new WebhookUrl('discord')],
        ]);

        $this->groups->rename($serverGroup, $data['name']);

        if ($request->has('alerts_settings_present')) {
            $serverGroup->alerts_override = $request->boolean('alerts_override');
            $serverGroup->alert_channel_email = $request->boolean('alert_channel_email');
            $serverGroup->alert_channel_slack = $request->boolean('alert_channel_slack');
            $serverGroup->alert_channel_discord = $request->boolean('alert_channel_discord');
            $serverGroup->alert_email = filled($data['alert_email'] ?? null)
                ? strtolower(trim((string) $data['alert_email']))
                : null;
            $serverGroup->alert_slack_webhook = filled($data['alert_slack_webhook'] ?? null)
                ? trim((string) $data['alert_slack_webhook'])
                : null;
            $serverGroup->alert_discord_webhook = filled($data['alert_discord_webhook'] ?? null)
                ? trim((string) $data['alert_discord_webhook'])
                : null;
            $serverGroup->save();
        }

        return back()->with('status', 'Group "'.$serverGroup->name.'" updated.');
    }

    public function destroy(Request $request, ServerGroup $serverGroup): RedirectResponse
    {
        $this->authorizeGroupManage($request, $serverGroup);

        $name = $serverGroup->name;
        $this->groups->delete($serverGroup);

        return back()->with('status', 'Group "'.$name.'" deleted. Servers are now ungrouped.');
    }

    private function authorizeGroupManage(Request $request, ServerGroup $group): void
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $user = $request->user();
        abort_unless((int) $group->user_id === (int) $user->id, 404);

        $teamId = $user->current_team_id;
        if ($teamId) {
            abort_unless((int) $group->team_id === (int) $teamId, 404);
        } else {
            abort_unless($group->team_id === null, 404);
        }
    }
}
