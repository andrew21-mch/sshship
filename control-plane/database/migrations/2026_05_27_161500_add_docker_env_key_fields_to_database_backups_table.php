<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            // For docker_container / docker_compose: allow explicit env-key mapping (no guessing).
            // Example: POSTGRES_USER / POSTGRES_PASSWORD / POSTGRES_DB or custom keys.
            $table->string('docker_env_mode', 32)->default('auto')->after('docker_compose_path'); // auto | env_keys
            $table->string('docker_env_user_key', 100)->nullable()->after('docker_env_mode');
            $table->string('docker_env_password_key', 100)->nullable()->after('docker_env_user_key');
            $table->string('docker_env_db_key', 100)->nullable()->after('docker_env_password_key');
        });
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropColumn([
                'docker_env_mode',
                'docker_env_user_key',
                'docker_env_password_key',
                'docker_env_db_key',
            ]);
        });
    }
};
