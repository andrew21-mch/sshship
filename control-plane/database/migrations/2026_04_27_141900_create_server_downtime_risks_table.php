<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_downtime_risks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('server_id')->unique();

            $table->unsignedInteger('score')->default(0); // 0-100
            $table->string('level', 16)->default('ok'); // ok|warn|high
            $table->json('reasons')->nullable(); // list<string>

            $table->timestamp('last_computed_at')->nullable();
            $table->timestamp('last_notified_at')->nullable();
            $table->string('last_notified_level', 16)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_downtime_risks');
    }
};

