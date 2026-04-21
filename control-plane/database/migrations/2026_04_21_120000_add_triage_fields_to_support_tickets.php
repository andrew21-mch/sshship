<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->string('priority', 16)->default('normal')->index();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete()->index();
            $table->timestamp('closed_at')->nullable()->index();

            // Lightweight denormalization for admin triage.
            $table->boolean('last_message_is_staff')->default(false)->index();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('last_staff_message_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_to_user_id');
            $table->dropColumn([
                'priority',
                'closed_at',
                'last_message_is_staff',
                'last_message_at',
                'last_staff_message_at',
            ]);
        });
    }
};

