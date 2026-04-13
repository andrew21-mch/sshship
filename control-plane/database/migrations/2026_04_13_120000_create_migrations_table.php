<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_migrations', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();

            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_server_id')->constrained('servers')->cascadeOnDelete();
            $table->foreignId('target_server_id')->constrained('servers')->cascadeOnDelete();

            $table->string('status', 32)->default('queued')->index();
            $table->string('executor_job_id')->nullable()->index();

            // What to move
            $table->boolean('migrate_files')->default(true);
            $table->text('files_paths')->nullable(); // newline-separated absolute paths

            // Database
            $table->string('db_engine', 16)->nullable(); // postgres|mysql|mongo|null
            $table->string('db_name')->nullable();
            $table->string('db_host')->nullable();
            $table->unsignedInteger('db_port')->nullable();
            $table->string('db_user')->nullable();
            $table->text('db_password')->nullable(); // encrypted cast
            $table->text('mongo_uri')->nullable();    // encrypted cast

            $table->longText('log')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_migrations');
    }
};

