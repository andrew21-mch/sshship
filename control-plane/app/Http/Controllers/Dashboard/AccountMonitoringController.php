<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\AccountMonitoringService;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountMonitoringController extends Controller
{
    public function __construct(
        private readonly AccountMonitoringService $monitoring,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $limits = PlanLimits::for($user);
        $canAlerts = $limits->can('alerts') || $limits->can('metrics');

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->with('latestMetric')
            ->orderBy('name')
            ->get();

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
            'infra_email_enabled' => ['sometimes', 'boolean'],
        ]);

        $user->alert_email = filled($data['alert_email'] ?? null)
            ? strtolower(trim((string) $data['alert_email']))
            : null;

        if (array_key_exists('infra_email_digest_minutes', $data)) {
            $user->infra_email_digest_minutes = (int) $data['infra_email_digest_minutes'];
        }

        // Checkbox: present = on when form includes the field
        if ($request->has('infra_email_enabled_present')) {
            $user->infra_email_enabled = $request->boolean('infra_email_enabled');
        }

        $user->save();

        return back()->with('status', 'Alert email settings updated.');
    }
}
