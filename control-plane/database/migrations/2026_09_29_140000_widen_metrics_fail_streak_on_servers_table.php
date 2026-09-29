<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * metrics_fail_streak was unsignedSmallInteger. On PostgreSQL that is signed smallint
 * (max 32767); a long-unreachable host overflowed and crashed servers:collect-metrics.
 * Widen to unsignedInteger and clamp any saturated values first.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Clamp before widening so a saturated smallint never blocks the ALTER.
        DB::table('servers')
            ->where('metrics_fail_streak', '>', 32767)
            ->update(['metrics_fail_streak' => 32767]);

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE servers ALTER COLUMN metrics_fail_streak TYPE integer USING metrics_fail_streak::integer');
            DB::statement('ALTER TABLE servers ALTER COLUMN metrics_fail_streak SET DEFAULT 0');
            DB::statement('ALTER TABLE servers ALTER COLUMN metrics_fail_streak SET NOT NULL');

            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('ALTER TABLE servers MODIFY metrics_fail_streak INT UNSIGNED NOT NULL DEFAULT 0');

            return;
        }

        Schema::table('servers', function (Blueprint $table) {
            $table->unsignedInteger('metrics_fail_streak')->default(0)->change();
        });
    }

    public function down(): void
    {
        DB::table('servers')
            ->where('metrics_fail_streak', '>', 32767)
            ->update(['metrics_fail_streak' => 32767]);

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE servers ALTER COLUMN metrics_fail_streak TYPE smallint USING LEAST(metrics_fail_streak, 32767)::smallint');
            DB::statement('ALTER TABLE servers ALTER COLUMN metrics_fail_streak SET DEFAULT 0');
            DB::statement('ALTER TABLE servers ALTER COLUMN metrics_fail_streak SET NOT NULL');

            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('ALTER TABLE servers MODIFY metrics_fail_streak SMALLINT UNSIGNED NOT NULL DEFAULT 0');

            return;
        }

        Schema::table('servers', function (Blueprint $table) {
            $table->unsignedSmallInteger('metrics_fail_streak')->default(0)->change();
        });
    }
};
