<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uptime_checks', function (Blueprint $table) {
            $table->string('keyword', 255)->nullable()->after('expected_status');
            $table->string('keyword_mode', 16)->default('contains')->after('keyword'); // contains|absent
            $table->boolean('check_ssl')->default(false)->after('keyword_mode');
            $table->unsignedSmallInteger('ssl_warn_days')->default(14)->after('check_ssl');
            $table->string('heartbeat_token', 64)->nullable()->unique()->after('ssl_warn_days');
            $table->unsignedInteger('heartbeat_grace_seconds')->nullable()->after('heartbeat_token');
            $table->timestamp('last_heartbeat_at')->nullable()->after('heartbeat_grace_seconds');
            $table->string('vantage', 24)->default('auto')->after('last_heartbeat_at'); // auto|control_plane|server|dual
        });
    }

    public function down(): void
    {
        Schema::table('uptime_checks', function (Blueprint $table) {
            $table->dropColumn([
                'keyword',
                'keyword_mode',
                'check_ssl',
                'ssl_warn_days',
                'heartbeat_token',
                'heartbeat_grace_seconds',
                'last_heartbeat_at',
                'vantage',
            ]);
        });
    }
};
