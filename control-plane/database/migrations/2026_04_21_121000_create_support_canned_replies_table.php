<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_canned_replies', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 128);
            $table->text('body');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('title');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_canned_replies');
    }
};

