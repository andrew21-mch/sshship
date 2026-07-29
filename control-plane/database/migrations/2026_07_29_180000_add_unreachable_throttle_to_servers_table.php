<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->unsignedSmallInteger('metrics_fail_streak')->default(0)->after('infra_health_ignore');
            $table->timestamp('unreachable_notified_at')->nullable()->after('metrics_fail_streak');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['metrics_fail_streak', 'unreachable_notified_at']);
        });
    }
};
