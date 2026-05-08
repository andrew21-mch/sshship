<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_buckets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storage_service_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['storage_service_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_buckets');
    }
};
