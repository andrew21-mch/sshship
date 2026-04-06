<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_backups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('db_type');               // mysql | postgres | sqlite
            $table->string('db_host')->default('127.0.0.1');
            $table->string('db_port')->default('3306');
            $table->string('db_name');
            $table->string('db_user')->nullable();
            $table->text('db_password')->nullable();  // encrypted
            $table->string('schedule');               // cron expression
            $table->boolean('enabled')->default(true);
            $table->string('storage_type')->default('server');  // server | s3
            $table->string('storage_path')->default('/var/backups/stackpilot');
            $table->string('s3_bucket')->nullable();
            $table->string('s3_region')->nullable();
            $table->text('s3_key')->nullable();       // encrypted
            $table->text('s3_secret')->nullable();    // encrypted
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_status')->nullable();  // success | failed
            $table->string('last_file')->nullable();
            $table->unsignedBigInteger('last_size_bytes')->nullable();
            $table->text('last_output')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backups');
    }
};
