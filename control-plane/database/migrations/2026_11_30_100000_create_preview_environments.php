<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('previews_enabled')->default(false)->after('keep_releases');
            // Base domain; each PR is served at pr-<n>.<preview_domain> (needs a wildcard DNS record).
            $table->string('preview_domain')->nullable()->after('previews_enabled');
            $table->boolean('preview_https')->default(true)->after('preview_domain');
            // Production env vars are NOT copied into previews unless this is on.
            $table->boolean('preview_inherit_env')->default(false)->after('preview_https');
            $table->text('preview_env')->nullable()->after('preview_inherit_env');
            $table->json('preview_build_commands')->nullable()->after('preview_env');
            $table->text('preview_start_command')->nullable()->after('preview_build_commands');
            $table->text('preview_stop_command')->nullable()->after('preview_start_command');
            $table->text('preview_nginx_template')->nullable()->after('preview_stop_command');
            $table->unsignedSmallInteger('preview_ttl_days')->default(7)->after('preview_nginx_template');
        });

        Schema::create('preview_environments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('server_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 16); // github | gitlab
            $table->unsignedInteger('pr_number');
            $table->string('title')->nullable();
            $table->string('branch');
            $table->string('head_sha', 64)->nullable();
            $table->string('author')->nullable();
            $table->string('pr_url', 500)->nullable();
            $table->string('status', 20)->default('queued');
            $table->string('hostname')->nullable();
            $table->unsignedInteger('port')->nullable();
            $table->unsignedBigInteger('last_deployment_id')->nullable();
            $table->string('comment_id', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('destroyed_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'provider', 'pr_number']);
            $table->index(['server_id', 'status']);
        });

        Schema::table('deployments', function (Blueprint $table) {
            $table->foreignId('preview_environment_id')->nullable()->after('rolled_back_to_id')
                ->constrained('preview_environments')->nullOnDelete();
            $table->foreignId('project_environment_id')->nullable()->after('preview_environment_id')
                ->constrained('project_environments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_environment_id');
            $table->dropConstrainedForeignId('preview_environment_id');
        });

        Schema::dropIfExists('preview_environments');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'previews_enabled', 'preview_domain', 'preview_https', 'preview_inherit_env', 'preview_env',
                'preview_build_commands', 'preview_start_command', 'preview_stop_command',
                'preview_nginx_template', 'preview_ttl_days',
            ]);
        });
    }
};
