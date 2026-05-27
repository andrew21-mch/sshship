<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('database_backups')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE database_backups ALTER COLUMN db_host DROP NOT NULL');
            DB::statement('ALTER TABLE database_backups ALTER COLUMN db_port DROP NOT NULL');

            return;
        }

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE database_backups MODIFY db_host VARCHAR(255) NULL');
            DB::statement('ALTER TABLE database_backups MODIFY db_port VARCHAR(255) NULL');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('database_backups')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement("UPDATE database_backups SET db_host = '127.0.0.1' WHERE db_host IS NULL");
            DB::statement("UPDATE database_backups SET db_port = '3306' WHERE db_port IS NULL");
            DB::statement("ALTER TABLE database_backups ALTER COLUMN db_host SET NOT NULL");
            DB::statement("ALTER TABLE database_backups ALTER COLUMN db_port SET NOT NULL");

            return;
        }

        if ($driver === 'mysql') {
            DB::statement("UPDATE database_backups SET db_host = '127.0.0.1' WHERE db_host IS NULL");
            DB::statement("UPDATE database_backups SET db_port = '3306' WHERE db_port IS NULL");
            DB::statement('ALTER TABLE database_backups MODIFY db_host VARCHAR(255) NOT NULL');
            DB::statement('ALTER TABLE database_backups MODIFY db_port VARCHAR(255) NOT NULL');
        }
    }
};
