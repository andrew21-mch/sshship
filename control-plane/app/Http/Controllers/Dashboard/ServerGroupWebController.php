<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ServerGroup;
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
        ]);

        $this->groups->rename($serverGroup, $data['name']);

        return back()->with('status', 'Group renamed.');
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
