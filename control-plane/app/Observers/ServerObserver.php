<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Server;
use App\Services\DefaultServerCriticalAlerts;
use App\Support\AuditMeta;

class ServerObserver
{
    public function created(Server $server): void
    {
        AuditLog::record('server.created', $server, [
            'name'     => $server->name,
            'host'     => $server->host,
            'port'     => $server->port,
            'ssh_user' => $server->ssh_user,
        ]);

        app(DefaultServerCriticalAlerts::class)->ensureFor($server);
    }

    public function updated(Server $server): void
    {
        $changes = AuditMeta::modelChanges($server);
        if ($changes === []) {
            return;
        }
        AuditLog::record('server.updated', $server, ['changes' => $changes]);
    }

    public function deleted(Server $server): void
    {
        AuditLog::record('server.deleted', $server, [
            'name' => $server->name,
            'host' => $server->host,
        ]);
    }
}
