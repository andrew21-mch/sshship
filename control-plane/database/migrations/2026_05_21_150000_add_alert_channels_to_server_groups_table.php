<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_groups', function (Blueprint $table) {
            $table->boolean('alerts_override')->default(false)->after('name');
            $table->boolean('alert_channel_email')->default(true)->after('alerts_override');
            $table->boolean('alert_channel_slack')->default(false)->after('alert_channel_email');
            $table->boolean('alert_channel_discord')->default(false)->after('alert_channel_slack');
            $table->string('alert_email')->nullable()->after('alert_channel_discord');
            $table->string('alert_slack_webhook', 2048)->nullable()->after('alert_email');
            $table->string('alert_discord_webhook', 2048)->nullable()->after('alert_slack_webhook');
        });
    }

    public function down(): void
    {
        Schema::table('server_groups', function (Blueprint $table) {
            $table->dropColumn([
                'alerts_override',
                'alert_channel_email',
                'alert_channel_slack',
                'alert_channel_discord',
                'alert_email',
                'alert_slack_webhook',
                'alert_discord_webhook',
            ]);
        });
    }
};
