<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uptime_incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uptime_check_id')->constrained('uptime_checks')->cascadeOnDelete();

            $table->string('status', 16)->default('open'); // open|resolved
            $table->timestamp('started_at')->index();
            $table->timestamp('resolved_at')->nullable()->index();

            $table->unsignedInteger('last_latency_ms')->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->text('last_error_message')->nullable();

            $table->timestamps();

            $table->index(['uptime_check_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uptime_incidents');
    }
};

