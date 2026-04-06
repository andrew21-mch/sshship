<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('deployment_type', 16);
            $table->string('repo_url')->nullable();
            $table->string('branch')->nullable();
            $table->string('upload_path')->nullable();
            $table->string('deploy_path');
            $table->json('build_commands');
            $table->text('git_deploy_key')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
