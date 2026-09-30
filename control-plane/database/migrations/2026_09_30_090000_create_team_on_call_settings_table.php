<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_on_call_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->foreignId('primary_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('backup_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedInteger('escalation_minutes')->default(15);
            $table->json('notify_channels')->nullable(); // ["email","slack","discord"]
            $table->timestamps();

            $table->unique(['team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_on_call_settings');
    }
};
