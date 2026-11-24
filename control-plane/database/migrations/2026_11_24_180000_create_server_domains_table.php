<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What is actually configured on a server: one row per hostname found in NGINX, with the
 * certificate NGINX really serves for it. Independent of projects.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('servers')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('hostname', 253);
            $table->string('nginx_file', 500)->nullable();
            $table->boolean('listens_https')->default(false);
            // Certificate served on 443 for this hostname (via SNI), if any.
            $table->boolean('has_certificate')->default(false);
            $table->boolean('certificate_matches')->default(false);
            $table->timestamp('certificate_expires_at')->nullable();
            $table->string('certificate_issuer', 255)->nullable();
            $table->string('certificate_path', 500)->nullable();
            $table->boolean('managed_by_certbot')->default(false);
            // HTTPS enable/renew from the UI.
            $table->string('ssl_status', 16)->nullable(); // issuing | failed | null
            $table->string('ssl_error', 500)->nullable();
            $table->text('ssl_log')->nullable();
            $table->timestamp('ssl_started_at')->nullable();
            $table->boolean('verified_public')->nullable(); // https://hostname reachable from the internet
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'hostname']);
        });

        Schema::table('servers', function (Blueprint $table) {
            $table->timestamp('domains_scanned_at')->nullable();
            $table->string('domains_scan_error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['domains_scanned_at', 'domains_scan_error']);
        });
        Schema::dropIfExists('server_domains');
    }
};
