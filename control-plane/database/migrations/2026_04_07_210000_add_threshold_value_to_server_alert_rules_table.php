<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_alert_rules', function (Blueprint $table): void {
            // Allows non-percent metrics (KB/s, steal/iowait %, etc.) without altering old column type.
            $table->float('threshold_value')->nullable()->after('threshold');
            $table->string('threshold_unit')->nullable()->after('threshold_value'); // %, kbps
        });
    }

    public function down(): void
    {
        Schema::table('server_alert_rules', function (Blueprint $table): void {
            $table->dropColumn(['threshold_value', 'threshold_unit']);
        });
    }
};

