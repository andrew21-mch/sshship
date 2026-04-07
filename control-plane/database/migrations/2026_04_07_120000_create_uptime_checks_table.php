<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uptime_checks', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();

            // Optional link to a managed resource.
            $table->foreignId('server_id')->nullable()->constrained('servers')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->cascadeOnDelete();

            $table->string('name', 128);
            $table->boolean('enabled')->default(true);

            // http | tcp
            $table->string('type', 16);

            // HTTP fields
            $table->text('url')->nullable();
            $table->unsignedSmallInteger('expected_status')->nullable(); // default 200 if null

            // TCP fields
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->nullable();

            // Interval + timeout
            $table->unsignedSmallInteger('interval_seconds')->default(60);
            $table->unsignedSmallInteger('timeout_seconds')->default(10);

            // Alerting
            $table->unsignedSmallInteger('failure_threshold')->default(3); // consecutive failures to open incident
            $table->unsignedSmallInteger('recovery_threshold')->default(1); // consecutive successes to resolve incident

            $table->timestamps();

            $table->index(['user_id', 'enabled', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uptime_checks');
    }
};

