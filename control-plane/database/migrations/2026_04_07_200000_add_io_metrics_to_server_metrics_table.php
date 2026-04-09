<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_metrics', function (Blueprint $table): void {
            // Rates are in KB/s to keep numbers readable
            $table->float('net_rx_kbps')->nullable()->after('load_avg');
            $table->float('net_tx_kbps')->nullable()->after('net_rx_kbps');
            $table->float('disk_read_kbps')->nullable()->after('net_tx_kbps');
            $table->float('disk_write_kbps')->nullable()->after('disk_read_kbps');

            // CPU sub-metrics (percent of time during 1s sample window)
            $table->float('cpu_iowait_percent')->nullable()->after('cpu_percent');
            $table->float('cpu_steal_percent')->nullable()->after('cpu_iowait_percent');
        });
    }

    public function down(): void
    {
        Schema::table('server_metrics', function (Blueprint $table): void {
            $table->dropColumn([
                'net_rx_kbps',
                'net_tx_kbps',
                'disk_read_kbps',
                'disk_write_kbps',
                'cpu_iowait_percent',
                'cpu_steal_percent',
            ]);
        });
    }
};

