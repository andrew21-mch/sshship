<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('openclaw_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 128);
            $table->string('token_hash', 64)->unique(); // sha256 hex
            $table->json('abilities')->nullable(); // ["read","deploy"]
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openclaw_tokens');
    }
};

