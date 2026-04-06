<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_metrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->float('cpu_percent')->nullable();
            $table->float('ram_used_mb')->nullable();
            $table->float('ram_total_mb')->nullable();
            $table->float('disk_used_gb')->nullable();
            $table->float('disk_total_gb')->nullable();
            $table->string('load_avg')->nullable();
            $table->timestamp('recorded_at');
            // Only keep 24h of 1-min samples → ~1440 rows per server
            $table->index(['server_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_metrics');
    }
};
