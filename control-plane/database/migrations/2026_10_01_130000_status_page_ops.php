<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_page_subscribers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_page_id')->constrained()->cascadeOnDelete();
            $table->string('email', 255);
            $table->string('confirm_token', 64)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('unsubscribe_token', 64)->unique();
            $table->timestamps();

            $table->unique(['status_page_id', 'email']);
        });

        Schema::create('status_page_maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_page_id')->constrained()->cascadeOnDelete();
            $table->string('title', 255);
            $table->text('body')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('notify_subscribers')->default(true);
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status_page_id', 'starts_at', 'ends_at']);
        });

        Schema::create('status_page_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_page_id')->constrained()->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('status', 32)->default('investigating'); // investigating|identified|monitoring|resolved
            $table->string('impact', 32)->default('major'); // none|minor|major|critical
            $table->boolean('notify_subscribers')->default(true);
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status_page_id', 'status']);
        });

        Schema::create('status_page_incident_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_page_incident_id')->constrained('status_page_incidents')->cascadeOnDelete();
            $table->string('status', 32);
            $table->text('body');
            $table->boolean('notify_subscribers')->default(true);
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_page_incident_updates');
        Schema::dropIfExists('status_page_incidents');
        Schema::dropIfExists('status_page_maintenances');
        Schema::dropIfExists('status_page_subscribers');
    }
};
