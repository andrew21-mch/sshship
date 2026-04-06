<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->boolean('zero_downtime')->default(false)->after('restart_command');
            $table->unsignedTinyInteger('keep_releases')->default(5)->after('zero_downtime');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['zero_downtime', 'keep_releases']);
        });
    }
};
