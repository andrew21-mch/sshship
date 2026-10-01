<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('alert_channel_pagerduty')->default(false)->after('alert_discord_webhook');
            $table->string('alert_pagerduty_routing_key', 128)->nullable()->after('alert_channel_pagerduty');
            $table->boolean('alert_channel_opsgenie')->default(false)->after('alert_pagerduty_routing_key');
            $table->string('alert_opsgenie_api_key', 255)->nullable()->after('alert_channel_opsgenie');
            $table->string('alert_opsgenie_responders', 512)->nullable()->after('alert_opsgenie_api_key');
            $table->boolean('alert_channel_webhook')->default(false)->after('alert_opsgenie_responders');
            $table->string('alert_outbound_webhook', 2048)->nullable()->after('alert_channel_webhook');
            $table->boolean('alert_channel_sms')->default(false)->after('alert_outbound_webhook');
            $table->string('alert_sms_phone', 32)->nullable()->after('alert_channel_sms');
            $table->string('alert_critical_min_severity', 16)->default('critical')->after('alert_sms_phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'alert_channel_pagerduty',
                'alert_pagerduty_routing_key',
                'alert_channel_opsgenie',
                'alert_opsgenie_api_key',
                'alert_opsgenie_responders',
                'alert_channel_webhook',
                'alert_outbound_webhook',
                'alert_channel_sms',
                'alert_sms_phone',
                'alert_critical_min_severity',
            ]);
        });
    }
};
