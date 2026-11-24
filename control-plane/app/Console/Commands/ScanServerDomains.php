<?php

namespace App\Console\Commands;

use App\Jobs\ScanServerDomainsJob;
use App\Models\Server;
use Illuminate\Console\Command;

class ScanServerDomains extends Command
{
    protected $signature = 'ssl:scan-servers {--server= : Only this server id}';
    protected $description = 'Queue a scan of every server for NGINX hostnames and the certificates they serve.';

    public function handle(): int
    {
        $q = Server::query()->select('id');
        if ($id = $this->option('server')) {
            $q->whereKey($id);
        }
        $n = 0;
        $q->chunkById(200, function ($servers) use (&$n) {
            foreach ($servers as $s) {
                ScanServerDomainsJob::dispatch($s->id);
                $n++;
            }
        });
        $this->info("Queued {$n} server scan(s).");

        return self::SUCCESS;
    }
}
