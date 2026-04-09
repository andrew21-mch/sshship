<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_alert_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('source'); // docker | systemd
            $table->string('target'); // container name or systemd unit
            $table->string('pattern'); // substring (case-insensitive by default in scanner)

            $table->unsignedSmallInteger('window_minutes')->default(5);
            $table->unsignedSmallInteger('threshold_count')->default(1);

            $table->boolean('notify_email')->default(false);
            $table->boolean('notify_slack')->default(false);
            $table->boolean('notify_discord')->default(false);
            $table->boolean('enabled')->default(true);

            $table->unsignedSmallInteger('cooldown_minutes')->default(30);
            $table->timestamp('last_alerted_at')->nullable();
            $table->timestamps();

            $table->index(['server_id', 'enabled']);
            $table->index(['user_id', 'enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_alert_rules');
    }
};

