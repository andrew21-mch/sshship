<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->boolean('notify_on_success')->default(true)->after('enabled');
            $table->boolean('notify_on_failure')->default(true)->after('notify_on_success');
            $table->string('notify_email')->nullable()->after('notify_on_failure');
        });
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropColumn(['notify_on_success', 'notify_on_failure', 'notify_email']);
        });
    }
};
