<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_filesystem_dailies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('mount', 255);
            $table->string('fs', 255)->nullable();
            $table->date('snapshot_date');
            $table->decimal('used_gb', 12, 3);
            $table->decimal('size_gb', 12, 3);
            $table->decimal('avail_gb', 12, 3)->nullable();
            $table->decimal('use_percent', 6, 2)->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'mount', 'snapshot_date'], 'fs_daily_server_mount_date_uq');
            $table->index(['server_id', 'snapshot_date'], 'fs_daily_server_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_filesystem_dailies');
    }
};
