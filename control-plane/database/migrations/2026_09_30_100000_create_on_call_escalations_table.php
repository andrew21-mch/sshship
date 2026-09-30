<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('on_call_escalations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 64);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('server_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('primary_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('backup_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('escalation_minutes')->default(15);
            $table->json('notify_channels')->nullable();
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link', 2048)->nullable();
            $table->string('chat_context', 128)->nullable();
            $table->timestamp('primary_notified_at')->nullable();
            $table->timestamp('backup_notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['resolved_at', 'backup_notified_at', 'primary_notified_at'], 'on_call_escalations_open_idx');
            $table->index(['team_id', 'source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('on_call_escalations');
    }
};
