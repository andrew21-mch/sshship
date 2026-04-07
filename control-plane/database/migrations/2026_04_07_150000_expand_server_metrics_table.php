<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_metrics', function (Blueprint $table): void {
            $table->float('swap_used_mb')->nullable()->after('ram_total_mb');
            $table->float('swap_total_mb')->nullable()->after('swap_used_mb');
            $table->float('inode_used_percent')->nullable()->after('disk_total_gb');

            // structured extras (optional; keep light to avoid huge rows)
            $table->json('filesystems')->nullable()->after('inode_used_percent');
            $table->json('top_processes')->nullable()->after('filesystems');
            $table->json('failed_services')->nullable()->after('top_processes');
        });
    }

    public function down(): void
    {
        Schema::table('server_metrics', function (Blueprint $table): void {
            $table->dropColumn([
                'swap_used_mb',
                'swap_total_mb',
                'inode_used_percent',
                'filesystems',
                'top_processes',
                'failed_services',
            ]);
        });
    }
};

