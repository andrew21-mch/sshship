<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uptime_check_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uptime_check_id')->constrained('uptime_checks')->cascadeOnDelete();

            $table->string('status', 16); // up|down
            $table->unsignedInteger('latency_ms')->nullable();

            // HTTP-specific
            $table->unsignedSmallInteger('http_status')->nullable();

            $table->text('error_message')->nullable();
            $table->timestamp('checked_at')->index();

            $table->index(['uptime_check_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uptime_check_results');
    }
};

