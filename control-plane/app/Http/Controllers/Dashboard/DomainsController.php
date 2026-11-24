<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\HttpsState;
use Illuminate\Http\Request;

/** Every project domain in the workspace with its HTTPS status and the next step to take. */
class DomainsController extends Controller
{
    public function index(Request $request)
    {
        $access = $this->teamAccess($request);
        $serverId = (int) $request->query('server', 0);

        $projects = $access->projectsQuery()
            ->with('server:id,name,host,public_id')
            ->when($serverId > 0, fn ($q) => $q->where('server_id', $serverId))
            ->orderBy('name')
            ->get();

        $rows = $projects->map(fn ($p) => ['project' => $p, 'https' => HttpsState::for($p)]);

        // Things that need attention first, then the rest.
        $order = ['failed' => 0, 'expired' => 1, 'expiring' => 2, 'not_set_up' => 3, 'issuing' => 4, 'active' => 5];
        $rows = $rows->sortBy(fn ($r) => $order[$r['https']['key']] ?? 9)->values();

        return view('domains.index', [
            'title' => __('Domains & HTTPS'),
            'rows' => $rows,
            'servers' => $access->serversQuery()->orderBy('name')->get(['id', 'name']),
            'serverId' => $serverId,
            'counts' => $rows->countBy(fn ($r) => $r['https']['key']),
        ]);
    }
}
