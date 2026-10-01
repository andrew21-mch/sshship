<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('alert_mute_until')->nullable()->after('alert_critical_min_severity');
        });

        Schema::create('alert_mute_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope', 32)->default('all'); // all|uptime|infra|project_health
            $table->string('reason', 255)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'starts_at', 'ends_at']);
            $table->index(['user_id', 'starts_at', 'ends_at']);
        });

        Schema::create('alert_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('fingerprint', 64);
            $table->string('title', 255);
            $table->string('source_type', 64);
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'fingerprint']);
            $table->index(['user_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_groups');
        Schema::dropIfExists('alert_mute_windows');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('alert_mute_until');
        });
    }
};
