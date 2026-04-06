<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployments', function (Blueprint $table): void {
            // Which server this deployment ran on (nullable for existing rows)
            $table->foreignId('server_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            // Groups all server deployments from a single "deploy all" trigger
            $table->string('deployment_group_id', 36)->nullable()->after('server_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table): void {
            $table->dropForeign(['server_id']);
            $table->dropColumn(['server_id', 'deployment_group_id']);
        });
    }
};
