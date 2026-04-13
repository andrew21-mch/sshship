<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_migrations', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->unsignedBigInteger('source_server_id');
            $table->unsignedBigInteger('target_server_id');

            $table->string('status', 24)->default('queued');
            $table->string('executor_job_id')->nullable();

            $table->string('db_engine', 16); // mysql|postgres|mongo
            $table->string('db_name')->nullable(); // mysql/postgres
            $table->string('db_host')->nullable();
            $table->unsignedInteger('db_port')->nullable();
            $table->string('db_user')->nullable();
            $table->text('db_password')->nullable();
            $table->text('mongo_uri')->nullable();

            $table->longText('log')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['source_server_id']);
            $table->index(['target_server_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_migrations');
    }
};

