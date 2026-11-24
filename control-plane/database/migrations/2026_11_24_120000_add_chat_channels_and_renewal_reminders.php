<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('alert_channel_telegram')->default(false);
            $table->string('telegram_chat_id', 64)->nullable();
            $table->boolean('alert_channel_whatsapp')->default(false);
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->boolean('renewal_reminders_enabled')->default(true);
            // Which reminder stage (d7, d3, d1, expired) was last sent, for which expiry date.
            $table->string('renewal_reminder_stage', 16)->nullable();
            $table->timestamp('renewal_reminder_for_expiry')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['alert_channel_telegram', 'telegram_chat_id', 'alert_channel_whatsapp']);
        });
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['renewal_reminders_enabled', 'renewal_reminder_stage', 'renewal_reminder_for_expiry']);
        });
    }
};
