<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\AccountMonitoringService;
use App\Services\PlanLimits;
use App\Services\ServerGroupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountMonitoringController extends Controller
{
    public function __construct(
        private readonly AccountMonitoringService $monitoring,
        private readonly ServerGroupService $serverGroups,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $limits = PlanLimits::for($user);
        $canAlerts = $limits->can('alerts') || $limits->can('metrics');

        $groupFilter = $request->query('group');
        $query = $this->teamAccess($request)
            ->serversQuery()
            ->with(['latestMetric', 'group'])
            ->orderBy('name');

        if ($groupFilter === 'none') {
            $query->whereNull('server_group_id');
        } elseif (is_string($groupFilter) && ctype_digit($groupFilter)) {
            $query->where('server_group_id', (int) $groupFilter);
        }

        $servers = $query->get();

        $rows = $canAlerts
            ? $this->monitoring->serverRows($servers)
            : [];

        $missingHost = collect($rows)->where('host_alerts_ready', false)->count();
        $missingUptime = collect($rows)->sum('projects_missing_uptime');

        return view('monitoring.index', [
            'title' => 'Monitoring',
            'user' => $user,
            'limits' => $limits,
            'canAlerts' => $canAlerts,
            'rows' => $rows,
            'servers' => $servers,
            'serverGroups' => $this->serverGroups->queryForUser($user)->get(),
            'groupFilter' => is_string($groupFilter) ? $groupFilter : null,
            'missingHost' => $missingHost,
            'missingUptime' => (int) $missingUptime,
            'canManage' => $this->teamAccess($request)->canManageActiveWorkspace(),
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('alerts') && $limits->cannot('metrics')) {
            return back()->with('error', 'Monitoring requires Starter or Pro.');
        }

        $data = $request->validate([
            'action' => ['required', 'in:host_alerts,project_uptime'],
            'server_ids' => ['nullable', 'array'],
            'server_ids.*' => ['integer'],
        ]);

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get();

        $result = match ($data['action']) {
            'host_alerts' => $this->monitoring->applyHostAlerts(
                $servers,
                $data['server_ids'] ?? [],
                $request->user(),
            ),
            'project_uptime' => $this->monitoring->applyProjectUptime(
                $servers,
                $data['server_ids'] ?? [],
                $request->user(),
            ),
        };

        $applied = count($result['applied']);
        $skipped = count($result['skipped']);

        return back()->with(
            'status',
            "Applied to {$applied} server(s). Skipped {$skipped}."
        );
    }

    public function updateAlertEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'alert_email' => ['nullable', 'email', 'max:255'],
            'infra_email_digest_minutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
            'unreachable_alert_cooldown_minutes' => ['sometimes', 'integer', 'min:60', 'max:10080'],
            'infra_email_enabled' => ['sometimes', 'boolean'],
            'alert_channel_email' => ['sometimes', 'boolean'],
            'alert_channel_slack' => ['sometimes', 'boolean'],
            'alert_channel_discord' => ['sometimes', 'boolean'],
            'alert_slack_webhook' => ['nullable', 'string', 'max:2048', new \App\Rules\WebhookUrl('slack')],
            'alert_discord_webhook' => ['nullable', 'string', 'max:2048', new \App\Rules\WebhookUrl('discord')],
        ]);

        $user->alert_email = filled($data['alert_email'] ?? null)
            ? strtolower(trim((string) $data['alert_email']))
            : null;

        if (array_key_exists('infra_email_digest_minutes', $data)) {
            $user->infra_email_digest_minutes = (int) $data['infra_email_digest_minutes'];
        }

        if (array_key_exists('unreachable_alert_cooldown_minutes', $data)) {
            $user->unreachable_alert_cooldown_minutes = (int) $data['unreachable_alert_cooldown_minutes'];
        }

        if ($request->has('alert_channels_present')) {
            $user->alert_channel_email = $request->boolean('alert_channel_email');
            $user->alert_channel_slack = $request->boolean('alert_channel_slack');
            $user->alert_channel_discord = $request->boolean('alert_channel_discord');
            // Keep digest master switch aligned with email channel.
            $user->infra_email_enabled = $user->alert_channel_email;
        } elseif ($request->has('infra_email_enabled_present')) {
            $user->infra_email_enabled = $request->boolean('infra_email_enabled');
            $user->alert_channel_email = $user->infra_email_enabled;
        }

        if (array_key_exists('alert_slack_webhook', $data)) {
            $user->alert_slack_webhook = filled($data['alert_slack_webhook'] ?? null)
                ? trim((string) $data['alert_slack_webhook'])
                : null;
        }
        if (array_key_exists('alert_discord_webhook', $data)) {
            $user->alert_discord_webhook = filled($data['alert_discord_webhook'] ?? null)
                ? trim((string) $data['alert_discord_webhook'])
                : null;
        }

        $user->save();

        return back()->with('status', 'Alert delivery settings updated.');
    }
}
