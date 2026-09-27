<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_systemd_watches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('unit', 200);
            $table->boolean('enabled')->default(true);
            $table->boolean('is_down')->default(false);
            $table->string('last_state', 64)->nullable();
            $table->timestamp('last_alerted_at')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'unit']);
            $table->index(['server_id', 'enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_systemd_watches');
    }
};
