<?php

namespace App\Console\Commands;

use App\Services\ServerService;
use Illuminate\Console\Command;

class DetectServerProviders extends Command
{
    protected $signature = 'servers:detect-providers
                            {--no-rdns : Skip reverse DNS (hostname patterns only)}
                            {--limit= : Max servers to process}';

    protected $description = 'Backfill cloud/VPS provider on servers that have none set (skips manual choices).';

    public function handle(ServerService $servers): int
    {
        $limit = $this->option('limit');
        $result = $servers->backfillProviders(
            tryReverseDns: ! $this->option('no-rdns'),
            limit: $limit !== null && $limit !== '' ? (int) $limit : null,
        );

        $this->info("Updated: {$result['updated']} · already set/skipped: {$result['skipped']} · unknown: {$result['unknown']}");

        return self::SUCCESS;
    }
}
