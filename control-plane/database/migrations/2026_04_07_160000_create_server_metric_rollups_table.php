<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_metric_rollups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('granularity'); // hour | day
            $table->timestamp('period_start'); // start of hour/day in app timezone

            $table->float('cpu_avg')->nullable();
            $table->float('cpu_max')->nullable();
            $table->float('ram_avg')->nullable();
            $table->float('disk_avg')->nullable();
            $table->float('swap_avg')->nullable();
            $table->float('inode_avg')->nullable();

            $table->unsignedSmallInteger('samples')->default(0);
            $table->timestamps();

            $table->unique(['server_id', 'granularity', 'period_start']);
            $table->index(['server_id', 'granularity', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_metric_rollups');
    }
};

