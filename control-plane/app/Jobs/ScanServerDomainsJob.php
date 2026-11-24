<?php

namespace App\Jobs;

use App\Models\Server;
use App\Services\Ssl\ServerTlsScanner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Background TLS/NGINX scan for one server (deduplicated while one is queued). */
class ScanServerDomainsJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 200;

    public int $uniqueFor = 300;

    public function __construct(public int $serverId) {}

    public function uniqueId(): string
    {
        return (string) $this->serverId;
    }

    public function handle(ServerTlsScanner $scanner): void
    {
        $server = Server::query()->find($this->serverId);
        if ($server) {
            $scanner->scan($server);
        }
    }
}
