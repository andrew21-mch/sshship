<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->string('execution_mode', 32)->default('direct')->after('db_password');
            $table->string('docker_container')->nullable()->after('execution_mode');
            $table->string('docker_compose_service')->nullable()->after('docker_container');
            $table->string('docker_compose_path')->nullable()->after('docker_compose_service');
        });
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropColumn([
                'execution_mode',
                'docker_container',
                'docker_compose_service',
                'docker_compose_path',
            ]);
        });
    }
};
