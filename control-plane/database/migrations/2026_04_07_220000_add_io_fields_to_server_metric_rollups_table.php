<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_metric_rollups', function (Blueprint $table): void {
            $table->float('net_rx_avg')->nullable()->after('inode_avg');
            $table->float('net_tx_avg')->nullable()->after('net_rx_avg');
            $table->float('disk_read_avg')->nullable()->after('net_tx_avg');
            $table->float('disk_write_avg')->nullable()->after('disk_read_avg');
            $table->float('iowait_avg')->nullable()->after('disk_write_avg');
            $table->float('steal_avg')->nullable()->after('iowait_avg');

            $table->float('net_rx_max')->nullable()->after('steal_avg');
            $table->float('net_tx_max')->nullable()->after('net_rx_max');
            $table->float('disk_read_max')->nullable()->after('net_tx_max');
            $table->float('disk_write_max')->nullable()->after('disk_read_max');
        });
    }

    public function down(): void
    {
        Schema::table('server_metric_rollups', function (Blueprint $table): void {
            $table->dropColumn([
                'net_rx_avg',
                'net_tx_avg',
                'disk_read_avg',
                'disk_write_avg',
                'iowait_avg',
                'steal_avg',
                'net_rx_max',
                'net_tx_max',
                'disk_read_max',
                'disk_write_max',
            ]);
        });
    }
};

