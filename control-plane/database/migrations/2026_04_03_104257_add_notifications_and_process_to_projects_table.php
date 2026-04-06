<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            // Notifications
            $table->boolean('notify_on_success')->default(false)->after('ssl_email');
            $table->boolean('notify_on_failure')->default(true)->after('notify_on_success');
            $table->string('notify_email')->nullable()->after('notify_on_failure');
            $table->string('notify_slack_url')->nullable()->after('notify_email');
            $table->string('notify_discord_url')->nullable()->after('notify_slack_url');

            // Process restart
            $table->string('restart_command')->nullable()->after('notify_discord_url');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn([
                'notify_on_success', 'notify_on_failure',
                'notify_email', 'notify_slack_url', 'notify_discord_url',
                'restart_command',
            ]);
        });
    }
};
