<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('on_call_rotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 128);
            $table->boolean('enabled')->default(true);
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedTinyInteger('handoff_weekday')->default(1); // 1=Mon … 7=Sun (ISO)
            $table->string('handoff_time', 8)->default('09:00'); // HH:MM
            $table->unsignedInteger('rotation_days')->default(7);
            $table->timestamp('anchor_at')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'name']);
        });

        Schema::create('on_call_rotation_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('on_call_rotation_id')->constrained('on_call_rotations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['on_call_rotation_id', 'user_id']);
            $table->index(['on_call_rotation_id', 'position']);
        });

        Schema::create('on_call_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'starts_at', 'ends_at']);
        });

        Schema::table('on_call_escalations', function (Blueprint $table) {
            $table->timestamp('acknowledged_at')->nullable()->after('backup_notified_at');
            $table->foreignId('acknowledged_by_user_id')->nullable()->after('acknowledged_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('team_on_call_settings', function (Blueprint $table) {
            $table->foreignId('active_rotation_id')->nullable()->after('backup_user_id')->constrained('on_call_rotations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('team_on_call_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_rotation_id');
        });

        Schema::table('on_call_escalations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('acknowledged_by_user_id');
            $table->dropColumn('acknowledged_at');
        });

        Schema::dropIfExists('on_call_overrides');
        Schema::dropIfExists('on_call_rotation_members');
        Schema::dropIfExists('on_call_rotations');
    }
};
