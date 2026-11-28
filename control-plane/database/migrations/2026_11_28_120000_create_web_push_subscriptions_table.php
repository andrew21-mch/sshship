<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Standard browser Web Push (VAPID). Works without Firebase.
        Schema::create('web_push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('endpoint_hash', 64)->unique();
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('device_label', 120)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            // 'critical' = only critical alerts; 'warning' = warnings + critical.
            $table->string('alert_push_min_severity', 16)->default('critical');
            $table->boolean('alert_push_recoveries')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_push_subscriptions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['alert_push_min_severity', 'alert_push_recoveries']);
        });
    }
};
