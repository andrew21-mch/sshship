<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_page_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('status_page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uptime_check_id')->constrained('uptime_checks')->cascadeOnDelete();

            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['status_page_id', 'uptime_check_id']);
            $table->index(['status_page_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_page_items');
    }
};

