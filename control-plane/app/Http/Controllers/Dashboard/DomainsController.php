<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\ScanServerDomainsJob;
use App\Rules\DomainNames;
use App\Support\HttpsState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Domains & HTTPS, per server: everything NGINX actually serves (from a scan of /etc/nginx and the
 * certificates on 443) plus project domains that are not configured on the server yet.
 */
class DomainsController extends Controller
{
    private const RESCAN_AFTER_HOURS = 6;

    public function index(Request $request)
    {
        $access = $this->teamAccess($request);
        $serverId = (int) $request->query('server', 0);

        // team_id / user_id are required: permission checks (canManageServer) read them.
        $allServers = $access->serversQuery()->orderBy('name')
            ->get(['id', 'public_id', 'name', 'host', 'ssh_user', 'sudo_password', 'team_id', 'user_id', 'domains_scanned_at', 'domains_scan_error', 'certificates_listed']);
        $servers = $serverId > 0 ? $allServers->where('id', $serverId)->values() : $allServers;
        $servers->load(['domains.project:id,name', 'certificates']);

        $projects = $access->projectsQuery()
            ->whereIn('server_id', $servers->pluck('id'))
            ->get();

        $groups = [];
        foreach ($servers as $server) {
            // Keep scans fresh without making the page wait on SSH.
            if ((! $server->domains_scanned_at || $server->domains_scanned_at->lt(now()->subHours(self::RESCAN_AFTER_HOURS)))
                && Cache::add('domains-scan-kick:'.$server->id, 1, now()->addMinutes(10))) {
                ScanServerDomainsJob::dispatch($server->id);
            }

            $hostnames = $server->domains->pluck('hostname')->all();
            $pending = $projects->where('server_id', $server->id)
                ->filter(function ($p) use ($hostnames) {
                    $names = DomainNames::split((string) $p->nginx_domain);

                    return $names === [] || array_diff($names, $hostnames) !== [];
                })
                ->map(fn ($p) => ['project' => $p, 'https' => HttpsState::for($p)])
                ->values();

            $groups[] = [
                'server' => $server,
                'domains' => $server->domains->sortBy(fn ($d) => [
                    ['failed' => 0, 'expired' => 1, 'mismatch' => 2, 'http' => 3, 'expiring' => 4, 'issuing' => 5, 'active' => 6][$d->state()] ?? 9,
                    $d->hostname,
                ])->values(),
                'pending' => $pending,
            ];
        }

        return view('domains.index', [
            'title' => __('Domains & HTTPS'),
            'groups' => $groups,
            'servers' => $allServers,
            'serverId' => $serverId,
            'canManage' => fn ($server) => $access->canManageServer($server),
        ]);
    }
}
