<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_environments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');               // e.g. "staging", "production"
            $table->string('branch')->nullable();  // override project branch
            $table->foreignId('server_id')->nullable()->constrained()->nullOnDelete();
            $table->string('deploy_path')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        // Per-environment env vars: extend project_env_vars with optional environment_id
        Schema::table('project_env_vars', function (Blueprint $table): void {
            $table->foreignId('environment_id')
                ->nullable()
                ->after('project_id')
                ->constrained('project_environments')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_env_vars', function (Blueprint $table): void {
            $table->dropForeign(['environment_id']);
            $table->dropColumn('environment_id');
        });
        Schema::dropIfExists('project_environments');
    }
};
