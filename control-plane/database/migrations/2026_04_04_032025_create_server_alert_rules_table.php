<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_alert_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('metric');          // cpu | ram | disk
            $table->string('operator');        // gt | lt
            $table->unsignedTinyInteger('threshold'); // percent 0-100
            $table->boolean('notify_email')->default(false);
            $table->boolean('notify_slack')->default(false);
            $table->boolean('notify_discord')->default(false);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('cooldown_minutes')->default(60);
            $table->timestamp('last_alerted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_alert_rules');
    }
};
