<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->foreignId('server_id')->nullable()->after('project_id')->constrained()->cascadeOnDelete();
        });

        DB::table('database_backups')
            ->whereNotNull('project_id')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $serverId = DB::table('projects')->where('id', $row->project_id)->value('server_id');
                    if ($serverId) {
                        DB::table('database_backups')->where('id', $row->id)->update(['server_id' => $serverId]);
                    }
                }
            });

        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropForeign(['project_id']);
        });

        Schema::table('database_backups', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->change();
            $table->foreign('project_id')->references('id')->on('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropForeign(['project_id']);
            $table->dropForeign(['server_id']);
        });

        Schema::table('database_backups', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable(false)->change();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->dropColumn('server_id');
        });
    }
};
