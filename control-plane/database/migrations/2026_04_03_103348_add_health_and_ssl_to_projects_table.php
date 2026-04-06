<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            // Health check
            $table->string('health_check_url')->nullable()->after('nginx_config');
            $table->string('health_check_status')->default('unknown')->after('health_check_url'); // unknown|up|down
            $table->timestamp('health_check_checked_at')->nullable()->after('health_check_status');

            // SSL
            $table->boolean('ssl_enabled')->default(false)->after('health_check_checked_at');
            $table->string('ssl_email')->nullable()->after('ssl_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn([
                'health_check_url',
                'health_check_status',
                'health_check_checked_at',
                'ssl_enabled',
                'ssl_email',
            ]);
        });
    }
};
