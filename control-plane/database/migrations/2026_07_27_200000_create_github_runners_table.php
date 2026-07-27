<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('github_runners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status')->default('pending'); // pending | provisioning | active | error | removing
            $table->string('scope', 16); // repo | org
            $table->string('github_url');
            $table->string('owner')->nullable();
            $table->string('repo')->nullable();
            $table->string('org')->nullable();
            $table->string('runner_name');
            $table->json('labels')->nullable();
            $table->string('install_path')->default('/opt/actions-runner');
            $table->text('github_pat');
            $table->unsignedBigInteger('github_runner_id')->nullable();
            $table->text('provision_output')->nullable();
            $table->timestamp('provisioned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('github_runners');
    }
};
